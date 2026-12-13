<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager;

/** Le opzioni del plugin nel database, senza caricamento automatico. */
final class Store
{
    public const string SETTINGS  = 'pls_ncm_settings';
    public const string LOG       = 'pls_ncm_log';
    public const string PENDING   = 'pls_ncm_pending';
    public const string PURGED_AT = 'pls_ncm_purged_at';

    /** Tutte le opzioni, per la disinstallazione. */
    public const array OPTIONS = [self::SETTINGS, self::LOG, self::PENDING, self::PURGED_AT];

    public const int LOG_SIZE = 20;

    /** Il dominio scelto a mano; vuoto se non serve sceglierlo. */
    public function domain(): string
    {
        $domain = $this->settings()['domain'] ?? '';

        return is_string($domain) ? $domain : '';
    }

    public function saveDomain(string $domain): void
    {
        $this->saveSettings(['domain' => $domain]);
    }

    /** Lo svuotamento automatico, acceso finché nessuno lo spegne. */
    public function isAutomatic(): bool
    {
        return (bool) ($this->settings()['automatic'] ?? true);
    }

    /** La casella dell'evento, anche con lo svuotamento automatico spento. */
    public function isSelected(Event $event): bool
    {
        $events = $this->settings()['events'] ?? [];

        // Un evento aggiunto da una versione nuova non è fra quelli salvati: vale il suo predefinito.
        return (bool) ((is_array($events) ? $events[$event->value] ?? null : null) ?? $event->enabledByDefault());
    }

    public function isEnabled(Event $event): bool
    {
        return $this->isAutomatic() && $this->isSelected($event);
    }

    /** @param list<string> $selected valori di Event; gli altri risultano spenti */
    public function saveAutomatic(bool $automatic, array $selected): void
    {
        $events = [];
        foreach (Event::cases() as $event) {
            $events[$event->value] = in_array($event->value, $selected, true);
        }
        $this->saveSettings(['automatic' => $automatic, 'events' => $events]);
    }

    /**
     * Lo svuotamento in attesa, se nessuno è riuscito dopo che è stato chiesto. Chi riesce non
     * cancella l'attesa: potrebbe essere più recente dell'inizio del suo svuotamento.
     */
    public function pending(): ?Pending
    {
        $pending = Pending::fromOption(self::fresh(self::PENDING));

        return $pending !== null && $pending->requestedAt >= (float) self::fresh(self::PURGED_AT) ? $pending : null;
    }

    public function savePending(Pending $pending): void
    {
        update_option(self::PENDING, $pending->toOption(), false);
    }

    public function clearPending(): void
    {
        delete_option(self::PENDING);
    }

    /** @param float $startedAt inizio dello svuotamento riuscito */
    public function savePurgedAt(float $startedAt): void
    {
        update_option(self::PURGED_AT, max($startedAt, (float) self::fresh(self::PURGED_AT)), false);
    }

    /** @return list<array{at: int, reason: string, status: string}> dal più recente */
    public function log(): array
    {
        $log = self::fresh(self::LOG);

        return is_array($log) ? array_values($log) : [];
    }

    public function addToLog(string $reason, Status $status): void
    {
        $entry = ['at' => time(), 'reason' => $reason, 'status' => $status->value];
        update_option(self::LOG, array_slice([$entry, ...$this->log()], 0, self::LOG_SIZE), false);
    }

    /** @return array<mixed> */
    private function settings(): array
    {
        $settings = get_option(self::SETTINGS, []);

        return is_array($settings) ? $settings : [];
    }

    /** @param array<string, mixed> $changes */
    private function saveSettings(array $changes): void
    {
        update_option(self::SETTINGS, [...$this->settings(), ...$changes], false);
    }

    /**
     * Il valore nel database, non quello letto a inizio richiesta: mentre si aspetta per
     * riprovare, un'altra richiesta può averlo cambiato.
     */
    private static function fresh(string $option): mixed
    {
        wp_cache_delete($option, 'options');
        $missing = wp_cache_get('notoptions', 'options');
        if (is_array($missing) && isset($missing[$option])) {
            unset($missing[$option]);
            wp_cache_set('notoptions', $missing, 'options');
        }

        return get_option($option);
    }
}
