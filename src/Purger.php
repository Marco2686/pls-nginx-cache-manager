<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager;

/** Sceglie il dominio, chiede lo svuotamento e ne registra l'esito. */
final class Purger
{
    public const string REASON_MANUAL = 'manual';

    public function __construct(
        private readonly SocketClient $client,
        private readonly Store $store,
    ) {
    }

    public function purgeNow(string $reason): Result
    {
        $startedAt = microtime(true);
        $result    = $this->purge();
        if ($result->status === Status::Purged) {
            $this->store->savePurgedAt($startedAt);
        }
        $this->store->addToLog($reason, $result->status);

        return $result;
    }

    private function purge(): Result
    {
        $domain = $this->store->domain();
        if ($domain === '') {
            // Senza una scelta salvata si usa l'unico dominio abilitato, chiesto ogni volta:
            // un valore conservato potrebbe non essere più quello giusto.
            $check = $this->client->check();
            if ($check->status !== Status::Ok) {
                return $check;
            }
            if (count($check->domains) !== 1) {
                return new Result(Status::DomainNotChosen);
            }
            $domain = $check->domains[0];
        }

        return $this->client->purge($domain);
    }
}
