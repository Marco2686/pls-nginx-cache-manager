<?php

declare(strict_types=1);

use PLS\NginxCacheManager\Store;

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

require_once __DIR__ . '/src/Store.php';

foreach (Store::OPTIONS as $option) {
    delete_option($option);
}
