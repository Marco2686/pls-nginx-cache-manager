<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager;

/** Le opzioni del plugin nel database, senza caricamento automatico. */
final class Store
{
    public const string SETTINGS = 'pls_ncm_settings';
    public const string LOG      = 'pls_ncm_log';

    /** Tutte le opzioni, per la disinstallazione. */
    public const array OPTIONS = [self::SETTINGS, self::LOG];

    public const int LOG_SIZE = 20;

    /** Il dominio scelto a mano; vuoto se non serve sceglierlo. */
    public function domain(): string
    {
        $settings = get_option(self::SETTINGS, []);
        $domain   = is_array($settings) ? ($settings['domain'] ?? '') : '';

        return is_string($domain) ? $domain : '';
    }

    public function saveDomain(string $domain): void
    {
        update_option(self::SETTINGS, ['domain' => $domain], false);
    }

    /** @return list<array{at: int, reason: string, status: string}> dal più recente */
    public function log(): array
    {
        $log = get_option(self::LOG, []);

        return is_array($log) ? array_values($log) : [];
    }

    public function addToLog(string $reason, Status $status): void
    {
        $entry = ['at' => time(), 'reason' => $reason, 'status' => $status->value];
        update_option(self::LOG, array_slice([$entry, ...$this->log()], 0, self::LOG_SIZE), false);
    }
}
