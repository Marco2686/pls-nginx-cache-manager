<?php
/**
 * Plugin Name:       PLS Nginx Cache Manager
 * Description:       Svuota la cache nginx di Plesk da WordPress. Serve il servizio pls-nginx-cache-manager-server installato sullo stesso server.
 * Version:           0.2.0
 * Requires at least: 7.2
 * Requires PHP:      8.4
 * Author:            Marco Presti
 * License:           GPL-2.0-or-later
 * Text Domain:       pls-nginx-cache-manager
 */

declare(strict_types=1);

namespace PLS\NginxCacheManager;

if (!defined('ABSPATH')) {
    exit;
}

const VERSION     = '0.2.0';
const PLUGIN_FILE = __FILE__;

// Autoload PSR-4 di src/ (niente Composer nello zip).
spl_autoload_register(static function (string $class): void {
    $prefix = __NAMESPACE__ . '\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_readable($file)) {
        require $file;
    }
});

register_deactivation_hook(__FILE__, static function (): void {
    array_map(wp_clear_scheduled_hook(...), AutoPurger::CRON_HOOKS);
});

add_action('plugins_loaded', static function (): void {
    (new Plugin())->register();
});
