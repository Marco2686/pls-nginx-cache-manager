<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager;

use PLS\NginxCacheManager\Admin\PurgeButton;
use PLS\NginxCacheManager\Admin\SettingsPage;

/** Compone le parti del plugin e registra TUTTI gli hook (qui e solo qui). */
final class Plugin
{
    private readonly PurgeButton $button;
    private readonly SettingsPage $settingsPage;

    public function __construct()
    {
        $client = new SocketClient(self::socketPath());
        $store  = new Store();

        $this->button       = new PurgeButton(new Purger($client, $store));
        $this->settingsPage = new SettingsPage($client, $store);
    }

    public function register(): void
    {
        add_action('admin_bar_menu', [$this->button, 'addToBar'], 90);
        add_action('admin_enqueue_scripts', [$this->button, 'enqueue']);
        add_action('wp_enqueue_scripts', [$this->button, 'enqueue']);
        add_action('wp_ajax_' . PurgeButton::ACTION, [$this->button, 'handle']);

        add_action('admin_menu', [$this->settingsPage, 'addMenu']);
        add_action('admin_post_' . SettingsPage::ACTION, [$this->settingsPage, 'save']);
    }

    /** Si cambia solo da wp-config.php con PLS_NCM_SOCKET, mai dal pannello. */
    private static function socketPath(): string
    {
        $path = defined('PLS_NCM_SOCKET') ? constant('PLS_NCM_SOCKET') : null;

        return is_string($path) && $path !== '' ? $path : SocketClient::DEFAULT_PATH;
    }
}
