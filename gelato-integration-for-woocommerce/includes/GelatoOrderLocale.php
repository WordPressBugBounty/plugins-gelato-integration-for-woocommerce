<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Saves the language the shopper used at checkout on the order, so that shipping notes can be sent in that language.
 */
class GelatoOrderLocale
{
    const META_KEY = '_gelato_order_locale';
    const SESSION_KEY = 'gelato_page_locale';

    public static function init()
    {
        $orderLocale = new GelatoOrderLocale();
        $orderLocale->register_hooks();
    }

    /**
     * The two checkout hooks run when the shopper places the order, and WooCommerce saves the order afterwards.
     *
     * @return void
     */
    public function register_hooks()
    {
        add_action('template_redirect', [$this, 'remember_page_locale']);
        // Classic checkout
        add_action('woocommerce_checkout_create_order', [$this, 'save_locale']);
        // Block checkout. Some WooCommerce versions also run it for the draft order; placing the order runs it
        // again, so the language used last is kept.
        add_action('woocommerce_store_api_checkout_update_order_from_request', [$this, 'save_locale']);
    }

    /**
     * On a shop with several languages, the checkout request itself is often in the default language, because its URL
     * does not contain the language. The page the shopper is looking at always has the right one.
     *
     * @return void
     */
    public function remember_page_locale()
    {
        try {
            // Pages and products only: a missing image or a feed is served in the default language
            if (!is_singular(['page', 'product']) || is_feed() || !WC()->session || !WC()->session->has_session()) {
                return;
            }

            WC()->session->set(self::SESSION_KEY, get_locale());
        } catch (Throwable $e) {
            return;
        }
    }

    /**
     * Must never stop a checkout, whatever other plugins do with the locale or the order.
     *
     * @param WC_Order $order
     * @return void
     */
    public function save_locale($order)
    {
        try {
            $locale = WC()->session ? WC()->session->get(self::SESSION_KEY) : null;
            if (!is_string($locale) || $locale === '') {
                $locale = get_locale();
            }
            if (!is_string($locale) || $locale === '') {
                return;
            }

            $order->update_meta_data(self::META_KEY, $locale);
        } catch (Throwable $e) {
            return;
        }
    }
}
