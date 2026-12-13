<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager;

/**
 * Esito di una richiesta. I valori fino a ServerError viaggiano sul socket (docs/protocol.md
 * nella repo del servizio); gli ultimi tre li decide il plugin.
 */
enum Status: string
{
    case Ok                 = 'ok';
    case Purged             = 'purged';
    case RetryLater         = 'retry_later';
    case InvalidRequest     = 'invalid_request';
    case UnsupportedVersion = 'unsupported_version';
    case NotAllowed         = 'not_allowed';
    case CommandFailed      = 'command_failed';
    case CommandTimeout     = 'command_timeout';
    case ServerError        = 'server_error';
    case Unreachable        = 'unreachable';
    case InvalidResponse    = 'invalid_response';
    case DomainNotChosen    = 'domain_not_chosen';

    /** Il codice di un errore del servizio; null se il servizio non può averlo mandato. */
    public static function fromErrorCode(mixed $code): ?self
    {
        $status = is_string($code) ? self::tryFrom($code) : null;

        return match ($status) {
            self::InvalidRequest, self::UnsupportedVersion, self::NotAllowed,
            self::CommandFailed, self::CommandTimeout, self::ServerError => $status,
            default => null,
        };
    }
}
