<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager\Admin;

use PLS\NginxCacheManager\AutoPurger;
use PLS\NginxCacheManager\Event;
use PLS\NginxCacheManager\Schedule;
use PLS\NginxCacheManager\SocketClient;
use PLS\NginxCacheManager\Status;
use PLS\NginxCacheManager\Store;

/** Impostazioni → Cache nginx: collegamento, svuotamento automatico, ultimi svuotamenti. */
final class SettingsPage
{
    public const string SLUG       = 'pls-nginx-cache-manager';
    public const string ACTION     = 'pls_ncm_save';
    public const string CAPABILITY = 'manage_options';

    public function __construct(
        private readonly SocketClient $client,
        private readonly Store $store,
        private readonly AutoPurger $autoPurger,
    ) {
    }

    /** @return array<string, list<Event>> gli eventi come si leggono nella pagina */
    private static function groups(): array
    {
        return [
            __('Contenuti', 'pls-nginx-cache-manager')     => [Event::ContentPublished, Event::ContentUpdated, Event::ContentRemoved, Event::TermsChanged, Event::MediaChanged, Event::StringsTranslated, Event::CustomFields],
            __('Aspetto', 'pls-nginx-cache-manager')       => [Event::MenuChanged, Event::WidgetsChanged, Event::ThemeSettings, Event::YoothemeTemplates, Event::ThemeSwitched],
            __('Aggiornamenti', 'pls-nginx-cache-manager') => [Event::CoreUpdated, Event::PluginsUpdated, Event::PluginToggled, Event::ThemesUpdated],
            __('Orario', 'pls-nginx-cache-manager')        => [Event::Nightly],
        ];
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
            'automatic'   => $this->store->isAutomatic(),
            'groups'      => self::groups(),
            'selected'    => array_filter(Event::cases(), $this->store->isSelected(...)),
            'pending'     => $this->store->pending(),
            'next_retry'  => wp_next_scheduled(Schedule::RETRY_HOOK),
            'log'         => $this->store->log(),
            'saved'       => isset($_GET['saved']) ? $_GET['saved'] === '1' : null,
        ];
        require dirname(__DIR__, 2) . '/templates/settings-page.php';
    }

    /**
     * admin_post_pls_ncm_save. Il dominio arriva solo se nella pagina c'era da sceglierlo, e si
     * accetta solo se il servizio lo dice abilitato.
     */
    public function save(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('Permessi insufficienti.', 'pls-nginx-cache-manager'), '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION);

        $valid = true;
        if (isset($_POST['domain'])) {
            $domain = is_string($_POST['domain']) ? sanitize_text_field(wp_unslash($_POST['domain'])) : '';
            $valid  = in_array($domain, $this->client->check()->domains, true);
            if ($valid) {
                $this->store->saveDomain($domain);
            }
        }
        // I nomi sconosciuti si scartano in Store, che parte dall'elenco degli eventi.
        $events = $_POST['events'] ?? [];
        $this->store->saveAutomatic(
            isset($_POST['automatic']),
            is_array($events) ? array_values(array_filter($events, is_string(...))) : []
        );
        $this->autoPurger->syncSchedule();

        wp_safe_redirect(add_query_arg(
            ['page' => self::SLUG, 'saved' => $valid ? '1' : '0'],
            admin_url('options-general.php')
        ));
        exit;
    }
}
