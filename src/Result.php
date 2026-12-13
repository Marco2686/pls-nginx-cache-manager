<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager;

final readonly class Result
{
    /** @param list<string> $domains domini abilitati, solo con Status::Ok */
    public function __construct(
        public Status $status,
        public array $domains = [],
        public int $retryAfter = 0,
    ) {
    }
}
