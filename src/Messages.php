<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager;

/** I testi per le persone: dicono cosa fare, senza dettagli tecnici del server. */
final class Messages
{
    public static function forResult(Result $result): string
    {
        return match ($result->status) {
            Status::Ok         => __('Collegamento funzionante.', 'pls-nginx-cache-manager'),
            Status::Purged     => __('Cache svuotata.', 'pls-nginx-cache-manager'),
            Status::RetryLater => sprintf(
                /* translators: %d: secondi da aspettare */
                _n('Riprova fra %d secondo.', 'Riprova fra %d secondi.', $result->retryAfter, 'pls-nginx-cache-manager'),
                $result->retryAfter
            ),
            Status::NotAllowed => __('Questo sito non è abilitato a svuotare la cache. Chiedi a chi amministra il server.', 'pls-nginx-cache-manager'),
            Status::DomainNotChosen => __('Il sito ha più domini: un amministratore deve sceglierne uno in Impostazioni → Cache nginx.', 'pls-nginx-cache-manager'),
            Status::Unreachable => __('Il servizio che svuota la cache non risponde. Riprova fra poco; se continua, avvisa chi amministra il server.', 'pls-nginx-cache-manager'),
            Status::UnsupportedVersion, Status::InvalidRequest, Status::InvalidResponse => __('Il plugin e il servizio sul server non si capiscono: uno dei due va aggiornato. Avvisa chi amministra il server.', 'pls-nginx-cache-manager'),
            Status::CommandFailed, Status::CommandTimeout, Status::ServerError => __('La cache non è stata svuotata. Riprova fra poco; se continua, avvisa chi amministra il server.', 'pls-nginx-cache-manager'),
        };
    }

    /** Esito in breve per l'elenco degli ultimi svuotamenti. */
    public static function outcome(string $status): string
    {
        return match (Status::tryFrom($status)) {
            Status::Purged          => __('Svuotata', 'pls-nginx-cache-manager'),
            Status::RetryLater      => __('Troppo presto, da riprovare', 'pls-nginx-cache-manager'),
            Status::NotAllowed      => __('Non riuscita: sito non abilitato', 'pls-nginx-cache-manager'),
            Status::DomainNotChosen => __('Non riuscita: dominio da scegliere', 'pls-nginx-cache-manager'),
            Status::Unreachable     => __('Non riuscita: il servizio non risponde', 'pls-nginx-cache-manager'),
            default                 => __('Non riuscita', 'pls-nginx-cache-manager'),
        };
    }

    public static function reason(string $reason): string
    {
        $event = Event::tryFrom($reason);

        return match (true) {
            $event !== null                   => self::event($event),
            $reason === Purger::REASON_MANUAL => __('A mano', 'pls-nginx-cache-manager'),
            default                           => $reason,
        };
    }

    public static function event(Event $event): string
    {
        return match ($event) {
            Event::ContentPublished  => __('Contenuto pubblicato, anche programmato', 'pls-nginx-cache-manager'),
            Event::ContentUpdated    => __('Contenuto pubblicato che viene modificato', 'pls-nginx-cache-manager'),
            Event::ContentRemoved    => __('Contenuto tolto dal sito', 'pls-nginx-cache-manager'),
            Event::TermsChanged      => __('Categorie, tag e altre tassonomie', 'pls-nginx-cache-manager'),
            Event::MediaChanged      => __('File della libreria media modificato o eliminato', 'pls-nginx-cache-manager'),
            Event::StringsTranslated => __('Traduzioni delle stringhe di Polylang', 'pls-nginx-cache-manager'),
            Event::CustomFields      => __('Campi personalizzati di un contenuto pubblicato', 'pls-nginx-cache-manager'),
            Event::MenuChanged       => __('Menu', 'pls-nginx-cache-manager'),
            Event::WidgetsChanged    => __('Widget', 'pls-nginx-cache-manager'),
            Event::ThemeSettings     => __('Impostazioni del tema e personalizzazione', 'pls-nginx-cache-manager'),
            Event::YoothemeTemplates => __('Modelli di pagina di YOOtheme', 'pls-nginx-cache-manager'),
            Event::ThemeSwitched     => __('Cambio di tema', 'pls-nginx-cache-manager'),
            Event::CoreUpdated       => __('Aggiornamento di WordPress e traduzioni', 'pls-nginx-cache-manager'),
            Event::PluginsUpdated    => __('Aggiornamento o installazione di plugin', 'pls-nginx-cache-manager'),
            Event::PluginToggled     => __('Plugin attivato o disattivato', 'pls-nginx-cache-manager'),
            Event::ThemesUpdated     => __('Aggiornamento o installazione di temi', 'pls-nginx-cache-manager'),
            Event::Nightly           => __('Ogni notte, poco dopo mezzanotte', 'pls-nginx-cache-manager'),
        };
    }
}
