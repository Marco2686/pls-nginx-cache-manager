<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager;

/**
 * Lo svuotamento automatico: un segno durante la richiesta, uno svuotamento solo alla fine,
 * nuovi tentativi con il cron se non riesce.
 */
final class AutoPurger
{
    public const int MAX_ATTEMPTS = 5;

    /** Dopo tanto tempo si avvisa anche se i tentativi non sono finiti: il cron può essere fermo. */
    private const int LATE_SECONDS = 1800;

    /** Più del tempo minimo fra due svuotamenti del servizio (10 secondi). */
    private const int MAX_WAIT_SECONDS = 12;

    /** La prima attesa può finire mentre un altro svuotamento è appena terminato. */
    private const int SHORT_WAITS = 2;

    /** Dopo un errore le altre richieste lasciano il lavoro al cron: non si accumulano processi PHP. */
    private const int PAUSE_SECONDS = 30;

    /** Il primo motivo della richiesta in corso; null se non c'è niente da svuotare. */
    private ?string $reason = null;

    /** Vero quando è il cron che riprova. */
    private bool $retrying = false;

    public function __construct(
        private readonly Purger $purger,
        private readonly Store $store,
        private readonly Schedule $schedule,
    ) {
    }

    /** Segna soltanto: cento modifiche nella stessa richiesta danno uno svuotamento. */
    public function mark(Event $event): void
    {
        if ($this->wants($event)) {
            $this->reason = $event->value;
        }
    }

    /** Falso se l'evento è spento o se c'è già un motivo: chi ascolta si risparmia i controlli. */
    public function wants(Event $event): bool
    {
        return $this->reason === null && $this->store->isEnabled($event);
    }

    /**
     * Azione shutdown, per ultima. Non si svuota qui: YOOtheme salva i modelli in questa azione e
     * altri plugin chiudono la sessione in funzioni registrate dopo. PHP esegue per ultime quelle
     * registrate durante la chiusura.
     */
    public function onShutdown(): void
    {
        if ($this->reason !== null) {
            register_shutdown_function($this->runAtEnd(...));
        }
    }

    public function runAtEnd(): void
    {
        if ($this->reason === null) {
            return;
        }
        $reason       = $this->reason;
        $this->reason = null;

        if (self::releaseBrowser()) {
            $this->purgeForChange($reason);
        } else {
            // Qui chi salva aspetterebbe la risposta del servizio: ci pensa il cron.
            $this->keepPending($reason, microtime(true));
            $this->schedule->planRetry();
        }
    }

    public function purgeForChange(string $reason): void
    {
        $now     = microtime(true);
        $pending = $this->store->pending();
        if ($pending !== null && $pending->waitingUntil > $now) {
            // Un'altra richiesta sta per riprovare, o il servizio ha appena dato errore.
            $this->keepPending($reason, $now, waitingUntil: $pending->waitingUntil);
            $this->schedule->planRetry();

            return;
        }

        // Si scrive prima di chiedere: se il processo viene chiuso a metà, la modifica non si perde.
        $this->keepPending($reason, $now);
        $result = $this->purger->purgeNow($reason);
        for ($i = 0; $i < self::SHORT_WAITS && self::isShortWait($result); $i++) {
            $this->keepPending($reason, $now, waitingUntil: microtime(true) + $result->retryAfter);
            $this->schedule->planRetry();
            sleep($result->retryAfter);
            if ($this->store->pending() === null) {
                return;
            }
            $result = $this->purger->purgeNow($reason);
        }
        if ($result->status === Status::Purged) {
            return;
        }

        // «Riprova» non è un errore: il servizio risponde, è solo presto.
        $failed  = $result->status !== Status::RetryLater;
        $pending = $this->keepPending(
            $reason,
            $now,
            // Contano solo i giri del cron: tanti salvataggi vicini non devono finire i tentativi.
            $failed && $this->retrying ? 1 : 0,
            $failed ? microtime(true) + self::PAUSE_SECONDS : 0.0
        );
        if ($pending->attempts < self::MAX_ATTEMPTS) {
            $this->schedule->planRetry();
        }
    }

    /** Cron: riprova lo svuotamento rimasto in attesa. */
    public function retry(): void
    {
        $pending = $this->store->pending();
        if ($pending === null) {
            return;
        }
        if ($this->store->isAutomatic()) {
            $this->reason ??= $pending->reason;
            $this->retrying = true;
        } else {
            $this->store->clearPending();
        }
    }

    /** Cron: i contenuti che cambiano con la data, senza che nessuno salvi niente. */
    public function night(): void
    {
        $this->mark(Event::Nightly);
        $this->syncSchedule();
    }

    /** Allinea il cron alle scelte salvate e a ciò che è in attesa. */
    public function syncSchedule(): void
    {
        if (!$this->store->isEnabled(Event::Nightly)) {
            $this->schedule->cancel(Schedule::NIGHT_HOOK);
        } else {
            $this->schedule->planNight();
        }

        $pending = $this->store->pending();
        if ($pending === null) {
            $this->schedule->cancel(Schedule::RETRY_HOOK);
        } elseif (!$this->store->isAutomatic()) {
            $this->schedule->cancel(Schedule::RETRY_HOOK);
            $this->store->clearPending();
        } elseif (
            $pending->attempts < self::MAX_ATTEMPTS
            // Una richiesta appena segnata di solito si sta svuotando adesso.
            && microtime(true) - $pending->requestedAt > Schedule::RETRY_SECONDS
        ) {
            $this->schedule->planRetry();
        }
    }

    /** Vero quando le persone devono saperlo: tentativi finiti, o attesa troppo lunga. */
    public function isStuck(): bool
    {
        $pending = $this->store->pending();

        return $pending !== null
            && ($pending->attempts >= self::MAX_ATTEMPTS
                || microtime(true) - $pending->firstRequestedAt > self::LATE_SECONDS);
    }

    private function keepPending(
        string $reason,
        float $requestedAt,
        int $failures = 0,
        float $waitingUntil = 0.0,
    ): Pending {
        $current = $this->store->pending();
        $pending = new Pending(
            $current->reason ?? $reason,
            max($requestedAt, $current->requestedAt ?? 0.0),
            $current->firstRequestedAt ?? $requestedAt,
            ($current->attempts ?? 0) + $failures,
            $waitingUntil
        );
        $this->store->savePending($pending);

        return $pending;
    }

    private static function isShortWait(Result $result): bool
    {
        return $result->status === Status::RetryLater && $result->retryAfter <= self::MAX_WAIT_SECONDS;
    }

    /** Manda la risposta al browser. Falso se questo PHP non sa farlo e chi salva aspetterebbe. */
    private static function releaseBrowser(): bool
    {
        ignore_user_abort(true);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        foreach (['fastcgi_finish_request', 'litespeed_finish_request'] as $finish) {
            if (function_exists($finish)) {
                $finish();

                return true;
            }
        }

        return PHP_SAPI === 'cli' || wp_doing_cron();
    }
}
