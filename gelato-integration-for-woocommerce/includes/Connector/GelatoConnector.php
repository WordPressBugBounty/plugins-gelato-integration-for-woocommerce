<?php

if (!defined('ABSPATH')) {
    exit;
}

class GelatoConnector
{
    public function getConnectUrl(): string
    {
        $params = [
            'domain' => trailingslashit(get_home_url()),
            'appHandle' => GelatoConfig::APP_HANDLE,
        ];

        return GelatoConfig::CONNECT_BASE_URL
            . '/stores/woocommerce/connect?'
            . http_build_query($params);
    }

    public function getDashboardUrl(): string
    {
        return GelatoConfig::DASHBOARD_URL;
    }

    public function isConnected(): bool
    {
        global $wpdb;

        $key = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}woocommerce_api_keys WHERE description LIKE %s ORDER BY last_access LIMIT 1",
            '%' . $wpdb->esc_like(GelatoConfig::API_KEY_PREFIX) . '%'
        ));

        return !empty($key) && $key->permissions === 'read_write';
    }

    public function resetConnection()
    {
        global $wpdb;

        // Plugin deletion can run while WooCommerce itself is inactive.
        if (!function_exists('wc_get_webhook')) {
            $this->resetWithoutWooCommerce($wpdb);

            return;
        }

        $this->deleteApiKeys($wpdb);

        $webhooks = $wpdb->get_results($wpdb->prepare(
            "SELECT webhook_id FROM {$wpdb->prefix}wc_webhooks WHERE name LIKE %s",
            '%' . $wpdb->esc_like(GelatoConfig::WEBHOOK_PREFIX) . '%'
        ));

        foreach ($webhooks as $webhookResult) {
            $webhook = wc_get_webhook($webhookResult->webhook_id);
            if ($webhook) {
                $webhook->delete(true);
            }
        }

        $this->invalidateWebhookCache();
    }

    private function resetWithoutWooCommerce($wpdb)
    {
        if ($this->tableExists($wpdb, 'woocommerce_api_keys')) {
            $this->deleteApiKeys($wpdb);
        }

        if ($this->tableExists($wpdb, 'wc_webhooks')) {
            $webhookIds = $wpdb->get_col($wpdb->prepare(
                "SELECT webhook_id FROM {$wpdb->prefix}wc_webhooks WHERE name LIKE %s",
                '%' . $wpdb->esc_like(GelatoConfig::WEBHOOK_PREFIX) . '%'
            ));
            foreach ($webhookIds as $webhookId) {
                wp_cache_delete($webhookId, 'webhooks');
            }

            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->prefix}wc_webhooks WHERE name LIKE %s",
                '%' . $wpdb->esc_like(GelatoConfig::WEBHOOK_PREFIX) . '%'
            ));
        }

        foreach (['active', 'paused', 'disabled', 'pending'] as $status) {
            delete_transient('woocommerce_webhook_ids_status_' . $status);
        }

        $this->invalidateWebhookCache();
    }

    private function deleteApiKeys($wpdb)
    {
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}woocommerce_api_keys WHERE description LIKE %s",
            '%' . $wpdb->esc_like(GelatoConfig::API_KEY_PREFIX) . '%'
        ));
    }

    private function invalidateWebhookCache()
    {
        if (class_exists('WC_Cache_Helper')) {
            WC_Cache_Helper::invalidate_cache_group('webhooks');
        }
    }

    private function tableExists($wpdb, $table)
    {
        $name = $wpdb->prefix . $table;
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($name)));

        return is_string($found) && strcasecmp($found, $name) === 0;
    }
}
