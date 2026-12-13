<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager\Admin;

use PLS\NginxCacheManager\Messages;
use PLS\NginxCacheManager\Purger;
use PLS\NginxCacheManager\Status;

use const PLS\NginxCacheManager\PLUGIN_FILE;
use const PLS\NginxCacheManager\VERSION;

/** Il pulsante «Svuota cache» nella barra in alto e la sua azione AJAX. */
final class PurgeButton
{
    public const string ACTION = 'pls_ncm_purge';

    /** Amministratori ed editor. */
    public const string CAPABILITY = 'edit_others_posts';

    private const string HANDLE = 'pls-ncm-purge-button';

    public function __construct(private readonly Purger $purger)
    {
    }

    public function addToBar(\WP_Admin_Bar $bar): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            return;
        }
        $bar->add_node([
            'id'    => 'pls-ncm-purge',
            'title' => esc_html__('Svuota cache', 'pls-nginx-cache-manager'),
            'href'  => '#',
            'meta'  => ['html' => '<span class="pls-ncm-status" role="status"></span>'],
        ]);
    }

    public function enqueue(): void
    {
        if (!is_admin_bar_showing() || !current_user_can(self::CAPABILITY)) {
            return;
        }
        wp_enqueue_style(self::HANDLE, plugins_url('assets/purge-button.css', PLUGIN_FILE), [], VERSION);
        wp_enqueue_script(
            self::HANDLE,
            plugins_url('assets/purge-button.js', PLUGIN_FILE),
            [],
            VERSION,
            ['strategy' => 'defer', 'in_footer' => true]
        );
        wp_localize_script(self::HANDLE, 'plsNcm', [
            'url'     => admin_url('admin-ajax.php'),
            'action'  => self::ACTION,
            'nonce'   => wp_create_nonce(self::ACTION),
            'working' => __('Svuoto la cache…', 'pls-nginx-cache-manager'),
            'expired' => self::expiredMessage(),
            'failed'  => __('Nessuna risposta dal sito. Riprova fra poco.', 'pls-nginx-cache-manager'),
        ]);
    }

    /** wp_ajax_pls_ncm_purge: solo POST, con permesso e nonce controllati qui. */
    public function handle(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_send_json_error(['message' => __('Richiesta non valida.', 'pls-nginx-cache-manager')], 405);
        }
        if (!current_user_can(self::CAPABILITY)) {
            wp_send_json_error(['message' => __('Non hai il permesso di svuotare la cache.', 'pls-nginx-cache-manager')], 403);
        }
        if (check_ajax_referer(self::ACTION, 'nonce', false) === false) {
            wp_send_json_error(['message' => self::expiredMessage()], 403);
        }

        $result = $this->purger->purgeNow(Purger::REASON_MANUAL);
        $body   = ['message' => Messages::forResult($result)];
        if ($result->status === Status::Purged) {
            wp_send_json_success($body);
        }
        wp_send_json_error($body);
    }

    private static function expiredMessage(): string
    {
        return __('Sessione scaduta: accedi di nuovo e ricarica la pagina.', 'pls-nginx-cache-manager');
    }
}
