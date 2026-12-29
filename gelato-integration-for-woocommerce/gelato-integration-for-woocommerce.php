<?php

/**
 * Plugin Name: Gelato Integration for WooCommerce
 * Plugin URI: https://
 * Description: This plugin helps to connect your WooCommerce store with Gelato .
 * Version: 1.3.5
 * Author: Gelato
 * Author URI: https://gelato.com
 * License: GPLv2 or later
 * Text Domain: gelato-integration-for-woocommerce
 */

define('GELATO_VERSION', '1.3.5');
define('GELATO_MINIMUM_WP_VERSION', '4.0');

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('add_action')) {
    echo 'Hi there!  I\'m just a plugin, not much I can do when called directly.';
    exit;
}

if (!defined('GELATO_PLUGIN_DIR')) {
    define('GELATO_PLUGIN_DIR', plugin_dir_path(__FILE__));
}

// Deactivation runs while this file is loaded. Uninstall uses uninstall.php so it
// does not depend on this file, and does not rewrite the uninstall_plugins option.
require_once GELATO_PLUGIN_DIR . 'includes/GelatoConfig.php';
require_once GELATO_PLUGIN_DIR . 'includes/Connector/GelatoConnector.php';
require_once GELATO_PLUGIN_DIR . 'includes/GelatoMain.php';

register_deactivation_hook(__FILE__, ['GelatoMain', 'reset_connection']);

class GelatoPlugin
{
    public function __construct()
    {
        add_action('plugins_loaded', [$this, 'init']);
    }

    public function init()
    {
        if (!class_exists('WC_Integration')) {
            return;
        }

        require_once GELATO_PLUGIN_DIR . 'includes/Pages/GelatoPageFactory.php';
        require_once GELATO_PLUGIN_DIR . 'includes/Pages/GelatoPage.php';
        require_once GELATO_PLUGIN_DIR . 'includes/Pages/GelatoMainPage.php';
        require_once GELATO_PLUGIN_DIR . 'includes/Pages/GelatoStatusPage.php';
        require_once GELATO_PLUGIN_DIR . 'includes/StatusChecker/GelatoStatusChecker.php';
        require_once GELATO_PLUGIN_DIR . 'includes/GelatoApiClientFactory.php';
        require_once GELATO_PLUGIN_DIR . 'includes/GelatoOrderLocale.php';
        require_once GELATO_PLUGIN_DIR . 'includes/GelatoRequestSigner.php';
        require_once GELATO_PLUGIN_DIR . 'includes/GelatoShipping.php';
        require_once GELATO_PLUGIN_DIR . 'includes/GelatoShippingApiClient.php';

        GelatoMain::init();
        GelatoShipping::init();
        GelatoOrderLocale::init();
    }

    public static function get_asset_path()
    {
        return trailingslashit(plugin_dir_url(__FILE__)) . 'assets/';
    }
}

new GelatoPlugin();
