<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager\Admin;

use PLS\NginxCacheManager\SocketClient;
use PLS\NginxCacheManager\Status;
use PLS\NginxCacheManager\Store;

/** Impostazioni → Cache nginx: stato del collegamento, dominio, ultimi svuotamenti. */
final class SettingsPage
{
    public const string SLUG       = 'pls-nginx-cache-manager';
    public const string ACTION     = 'pls_ncm_save';
    public const string CAPABILITY = 'manage_options';

    public function __construct(
        private readonly SocketClient $client,
        private readonly Store $store,
    ) {
    }

    public function addMenu(): void
    {
        add_options_page(
            __('Cache nginx', 'pls-nginx-cache-manager'),
            __('Cache nginx', 'pls-nginx-cache-manager'),
            self::CAPABILITY,
            self::SLUG,
            [$this, 'render']
        );
    }

    public function render(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            return;
        }
        $check  = $this->client->check();
        $chosen = $this->store->domain();
        $view   = [
            'check'       => $check,
            'chosen'      => $chosen,
            // Con un dominio solo non c'è niente da scegliere, a meno che la scelta salvata
            // non sia più valida.
            'must_choose' => $check->status === Status::Ok
                && (count($check->domains) > 1 || ($chosen !== '' && !in_array($chosen, $check->domains, true))),
            'log'         => $this->store->log(),
            'saved'       => isset($_GET['saved']) ? $_GET['saved'] === '1' : null,
        ];
        require dirname(__DIR__, 2) . '/templates/settings-page.php';
    }

    /** admin_post_pls_ncm_save: accetta solo un dominio che il servizio dice abilitato. */
    public function save(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('Permessi insufficienti.', 'pls-nginx-cache-manager'), '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION);

        $domain = $_POST['domain'] ?? '';
        $domain = is_string($domain) ? sanitize_text_field(wp_unslash($domain)) : '';
        $valid  = in_array($domain, $this->client->check()->domains, true);
        if ($valid) {
            $this->store->saveDomain($domain);
        }
        wp_safe_redirect(add_query_arg(
            ['page' => self::SLUG, 'saved' => $valid ? '1' : '0'],
            admin_url('options-general.php')
        ));
        exit;
    }
}
