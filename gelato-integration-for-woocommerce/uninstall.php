<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

require_once __DIR__ . '/includes/GelatoConfig.php';
require_once __DIR__ . '/includes/Connector/GelatoConnector.php';

$gelatoConnector = new GelatoConnector();
$gelatoConnector->resetConnection();
