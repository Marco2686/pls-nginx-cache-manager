<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager;

use PLS\NginxCacheManager\Admin\FailureNotice;
use PLS\NginxCacheManager\Admin\PurgeButton;
use PLS\NginxCacheManager\Admin\SettingsPage;

/** Compone le parti del plugin e registra TUTTI gli hook (qui e solo qui). */
final class Plugin
{
    private readonly PurgeButton $button;
    private readonly SettingsPage $settingsPage;
    private readonly FailureNotice $notice;
    private readonly AutoPurger $autoPurger;
    private readonly ChangeWatcher $watcher;

    public function __construct()
    {
        $client = new SocketClient(self::socketPath());
        $store  = new Store();

        $purger = new Purger($client, $store);

        $this->autoPurger   = new AutoPurger($purger, $store);
        $this->watcher      = new ChangeWatcher($this->autoPurger);
        $this->button       = new PurgeButton($purger);
        $this->settingsPage = new SettingsPage($client, $store, $this->autoPurger);
        $this->notice       = new FailureNotice($this->autoPurger);

        // Lo svuotamento parte a fine richiesta: se si sta aggiornando questo plugin, i file sono
        // già quelli nuovi. Tutte le classi che servono si caricano adesso.
        foreach ([Event::class, Pending::class, Result::class, Status::class] as $class) {
            class_exists($class);
        }
    }

    public function register(): void
    {
        add_action('admin_bar_menu', [$this->button, 'addToBar'], 90);
        add_action('admin_enqueue_scripts', [$this->button, 'enqueue']);
        add_action('wp_enqueue_scripts', [$this->button, 'enqueue']);
        add_action('wp_ajax_' . PurgeButton::ACTION, [$this->button, 'handle']);

        add_action('admin_menu', [$this->settingsPage, 'addMenu']);
        add_action('admin_post_' . SettingsPage::ACTION, [$this->settingsPage, 'save']);
        add_action('admin_notices', [$this->notice, 'render']);

        $this->watcher->register();
        add_action('pls_ncm_request_purge', [$this->autoPurger, 'request']);
        add_action('shutdown', [$this->autoPurger, 'onShutdown'], PHP_INT_MAX);
        add_action(AutoPurger::RETRY_HOOK, [$this->autoPurger, 'retry']);
        add_action(AutoPurger::NIGHT_HOOK, [$this->autoPurger, 'night']);
        add_action('admin_init', function (): void {
            if (!wp_doing_ajax()) {
                $this->autoPurger->syncSchedule();
            }
        });
    }

    /** Si cambia solo da wp-config.php con PLS_NCM_SOCKET, mai dal pannello. */
    private static function socketPath(): string
    {
        $path = defined('PLS_NCM_SOCKET') ? constant('PLS_NCM_SOCKET') : null;

        return is_string($path) && $path !== '' ? $path : SocketClient::DEFAULT_PATH;
    }
}
