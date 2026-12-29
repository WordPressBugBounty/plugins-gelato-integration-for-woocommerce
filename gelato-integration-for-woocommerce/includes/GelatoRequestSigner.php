<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Signs the plugin's calls to Gelato (shipping rates, connection health) so Gelato can tell them from forged ones.
 *
 * Scheme, the same in Gelato's API:
 * - headers x-gelato-timestamp (unix seconds) and x-gelato-signature
 * - signature = hex HMAC-SHA256 over "<timestamp>\n<METHOD>\n<path>\n<payload>", keyed with the random secret
 *   Gelato set on this store's Gelato webhooks
 * - payload: the raw body for POST, "host=<host>&appHandle=<appHandle>" for the connection-health GET
 *
 * Stores whose webhooks still carry the old md5 secret (32 characters) are not signed: Gelato does not accept that
 * key, so those calls go out unsigned, as before. Every call also sends x-gelato-plugin-version.
 *
 * The secret is read through WooCommerce's webhook API, once per signer instance. Each rates call and each
 * connection-health check uses its own signer, so a secret rotated by a reconnect is picked up by the next call.
 */
class GelatoRequestSigner
{
    const TIMESTAMP_HEADER = 'x-gelato-timestamp';
    const SIGNATURE_HEADER = 'x-gelato-signature';
    const PLUGIN_VERSION_HEADER = 'x-gelato-plugin-version';

    // bin2hex(random_bytes(32)) on Gelato's side
    const RANDOM_SECRET_LENGTH = 64;

    const SIGNATURE_REFUSED_CODE = 403;

    /**
     * @var string|null|false false until read
     */
    private $secret = false;

    /**
     * @param string $method
     * @param string $path
     * @param string $payload
     * @param int|null $timestamp
     *
     * @return array the headers to add to the request
     */
    public function get_headers($method, $path, $payload, $timestamp = null)
    {
        $headers = [self::PLUGIN_VERSION_HEADER => defined('GELATO_VERSION') ? GELATO_VERSION : ''];

        $secret = $this->get_webhook_secret();
        if ($secret === null) {
            return $headers;
        }

        $timestamp = (string) ($timestamp === null ? time() : $timestamp);
        $headers[self::TIMESTAMP_HEADER] = $timestamp;
        $headers[self::SIGNATURE_HEADER] = self::sign($secret, $timestamp, $method, $path, $payload);

        return $headers;
    }

    public static function sign($secret, $timestamp, $method, $path, $payload)
    {
        return hash_hmac(
            'sha256',
            $timestamp . "\n" . strtoupper($method) . "\n" . $path . "\n" . $payload,
            $secret
        );
    }

    public static function connection_health_payload($host, $appHandle)
    {
        return 'host=' . $host . '&appHandle=' . $appHandle;
    }

    /**
     * Sends the request and, if Gelato refuses its signature with 403 (e.g. right after a reconnect, before the
     * webhooks carry the new secret), sends it once more unsigned, while Gelato still accepts unsigned calls.
     *
     * @param array $headers
     * @param callable $send function (array $headers) returning the WordPress HTTP response
     *
     * @return array|WP_Error the last response
     */
    public static function send_with_unsigned_retry(array $headers, callable $send)
    {
        $response = $send($headers);

        if (
            self::is_signed($headers)
            && wp_remote_retrieve_response_code($response) == self::SIGNATURE_REFUSED_CODE
        ) {
            $response = $send(self::without_signature($headers));
        }

        return $response;
    }

    /**
     * Headers without a signature, for the one unsigned retry after Gelato refused the signature.
     */
    public static function without_signature(array $headers)
    {
        unset($headers[self::TIMESTAMP_HEADER], $headers[self::SIGNATURE_HEADER]);

        return $headers;
    }

    public static function is_signed(array $headers)
    {
        return isset($headers[self::SIGNATURE_HEADER]);
    }

    /**
     * The random secret of the newest of this plugin's Gelato webhooks that has one, or null when none has one yet
     * or WooCommerce's webhook API is not available.
     *
     * @return string|null
     */
    public function get_webhook_secret()
    {
        if ($this->secret === false) {
            $this->secret = self::read_webhook_secret();
        }

        return $this->secret;
    }

    public static function is_random_secret($secret)
    {
        return is_string($secret)
            && preg_match('/^[0-9a-f]{' . self::RANDOM_SECRET_LENGTH . '}$/i', $secret) === 1;
    }

    /**
     * @return string|null
     */
    private static function read_webhook_secret()
    {
        if (!class_exists('WC_Data_Store') || !function_exists('wc_get_webhook')) {
            return null;
        }

        $prefix = GelatoConfig::WEBHOOK_PREFIX . ' |';

        try {
            // A name search, any status: a webhook WooCommerce disabled after failed deliveries keeps its secret
            $webhookIds = WC_Data_Store::load('webhook')->search_webhooks(['search' => $prefix, 'limit' => -1]);
        } catch (Exception $exception) {
            return null;
        }

        $secret = null;
        $newest = null;
        foreach ((array) $webhookIds as $webhookId) {
            $webhook = wc_get_webhook($webhookId);
            // The search matches the name anywhere; only this plugin's webhooks start with the prefix
            if (!$webhook || stripos((string) $webhook->get_name(), $prefix) !== 0) {
                continue;
            }

            $candidate = $webhook->get_secret();
            if (!self::is_random_secret($candidate)) {
                continue;
            }

            $modified = $webhook->get_date_modified();
            $order = [$modified ? $modified->getTimestamp() : 0, (int) $webhook->get_id()];
            if ($newest === null || self::is_newer($order, $newest)) {
                $newest = $order;
                $secret = $candidate;
            }
        }

        return $secret;
    }

    /**
     * Newest first by modification time, then by id.
     */
    private static function is_newer(array $order, array $than)
    {
        return $order[0] !== $than[0] ? $order[0] > $than[0] : $order[1] > $than[1];
    }
}
