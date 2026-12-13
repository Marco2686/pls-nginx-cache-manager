<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager;

/**
 * Gli eventi del plugin nel cron di WordPress. WordPress riscrive l'elenco intero dalla copia letta
 * a inizio richiesta: prima di scrivere si rilegge, o si cancellerebbero gli eventi aggiunti nel
 * frattempo da altri, come un articolo programmato.
 */
final class Schedule
{
    public const string RETRY_HOOK = 'pls_ncm_retry';
    public const string NIGHT_HOOK = 'pls_ncm_night';

    /** Da togliere quando il plugin si spegne. */
    public const array HOOKS = [self::RETRY_HOOK, self::NIGHT_HOOK];

    public const int RETRY_SECONDS = 60;

    public function planRetry(): void
    {
        // Si rilegge sempre: dopo un'attesa l'evento visto prima può essere già partito.
        self::refresh();
        if (wp_next_scheduled(self::RETRY_HOOK) === false) {
            wp_schedule_single_event(time() + self::RETRY_SECONDS, self::RETRY_HOOK);
        }
    }

    public function planNight(): void
    {
        if (wp_next_scheduled(self::NIGHT_HOOK) !== false) {
            return;
        }
        self::refresh();
        if (wp_next_scheduled(self::NIGHT_HOOK) === false) {
            wp_schedule_single_event(self::nextNight(), self::NIGHT_HOOK);
        }
    }

    public function cancel(string $hook): void
    {
        if (wp_next_scheduled($hook) !== false) {
            self::refresh();
            wp_clear_scheduled_hook($hook);
        }
    }

    private static function refresh(): void
    {
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete('cron', 'options');
    }

    /** Cinque minuti dopo la prossima mezzanotte del sito, anche quando cambia l'ora. */
    private static function nextNight(): int
    {
        $today = new \DateTimeImmutable('today 00:05', wp_timezone());

        return ($today->getTimestamp() > time() ? $today : $today->modify('+1 day'))->getTimestamp();
    }
}
