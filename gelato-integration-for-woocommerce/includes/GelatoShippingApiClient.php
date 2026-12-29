<?php

if (!defined('ABSPATH')) {
    exit;
}

class GelatoShippingApiClient
{
    private $url;
    private $storeDomain;

    public function __construct($url, $storeDomain)
    {
        $this->url = $url;
        $this->storeDomain = $storeDomain;
    }

    public function calculate_gelato_shipping_flat_rates(array $rateRequestDto): array
    {
        return $this->post_rates(GelatoApiClientFactory::API_FLAT_RATE_SHIPPING_URL, $rateRequestDto);
    }

    public function calculate_gelato_shipping_live_rates(array $rateRequestDto): array
    {
        return $this->post_rates(GelatoApiClientFactory::API_LIVE_RATE_SHIPPING_URL, $rateRequestDto);
    }

    private function post_rates($path, array $rateRequestDto): array
    {
        // Signed over the exact bytes that are sent
        $body = json_encode($rateRequestDto);
        $headers = array_merge(
            $this->buildHeaders(),
            (new GelatoRequestSigner())->get_headers('POST', $path, $body)
        );

        $send = function (array $headers) use ($path, $body) {
            return $this->send($path, $headers, $body);
        };
        $response = GelatoRequestSigner::send_with_unsigned_retry($headers, $send);

        if (wp_remote_retrieve_response_code($response) == 200) {
            return json_decode(wp_remote_retrieve_body($response), true);
        }

        return [];
    }

    private function send($path, array $headers, $body)
    {
        return wp_remote_post(
            $this->url . $path,
            [
                'timeout' => 60,
                'headers' => $headers,
                'body' => $body,
            ]
        );
    }

    private function buildHeaders(): array
    {
        return [
            'Content-Type' => 'application/json',
            'x-wc-webhook-source' => $this->storeDomain,
            'x-gelato-app-handle' => GelatoConfig::APP_HANDLE,
        ];
    }
}
