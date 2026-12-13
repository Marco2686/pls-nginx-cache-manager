<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager;

/** Uno svuotamento chiesto e non ancora riuscito. I momenti sono in secondi, con i decimali. */
final readonly class Pending
{
    public function __construct(
        public string $reason,
        public float $requestedAt,
        public float $firstRequestedAt,
        public int $attempts = 0,
        /** Fino a quando le altre richieste non devono provare da sole. */
        public float $waitingUntil = 0.0,
    ) {
    }

    public static function fromOption(mixed $value): ?self
    {
        if (!is_array($value) || !is_numeric($value['requested_at'] ?? null)) {
            return null;
        }

        return new self(
            is_string($value['reason'] ?? null) ? $value['reason'] : '',
            (float) $value['requested_at'],
            (float) ($value['first_requested_at'] ?? $value['requested_at']),
            (int) ($value['attempts'] ?? 0),
            (float) ($value['waiting_until'] ?? 0)
        );
    }

    /** @return array<string, string|float|int> */
    public function toOption(): array
    {
        return [
            'reason'             => $this->reason,
            'requested_at'       => $this->requestedAt,
            'first_requested_at' => $this->firstRequestedAt,
            'attempts'           => $this->attempts,
            'waiting_until'      => $this->waitingUntil,
        ];
    }
}
