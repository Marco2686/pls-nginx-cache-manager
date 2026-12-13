<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager;

/**
 * Parla con il servizio: una riga JSON di richiesta, una di risposta. Non lancia mai
 * eccezioni e non supera mai i suoi tempi: il sito non deve dipendere dal servizio.
 */
final class SocketClient
{
    public const string DEFAULT_PATH = '/run/pls-nginx-cache/purge.sock';

    private const int PROTOCOL_VERSION = 1;
    private const int MAX_REPLY        = 65536;

    // Più del servizio (10 s) e meno del browser: l'ordine è in docs/protocol.md.
    public function __construct(
        private readonly string $path = self::DEFAULT_PATH,
        private readonly float $connectSeconds = 1.0,
        private readonly float $checkSeconds = 3.0,
        private readonly float $purgeSeconds = 12.0,
    ) {
    }

    /** Chiede i domini abilitati per questo sito. Non svuota niente. */
    public function check(): Result
    {
        return $this->send(['action' => 'check'], $this->checkSeconds, Status::Ok);
    }

    public function purge(string $domain): Result
    {
        return $this->send(['action' => 'purge', 'domain' => $domain], $this->purgeSeconds, Status::Purged);
    }

    /** @param array<string, string> $request */
    private function send(array $request, float $seconds, Status $success): Result
    {
        $line = json_encode(['v' => self::PROTOCOL_VERSION] + $request);
        if ($line === false) {
            return new Result(Status::InvalidRequest);
        }

        // Socket assente o chiuso in anticipo sono esiti previsti: niente avvisi nel log.
        $stream = @stream_socket_client('unix://' . $this->path, $code, $message, $this->connectSeconds);
        if ($stream === false) {
            return new Result(Status::Unreachable);
        }
        stream_set_blocking($stream, false);

        // Il rifiuto può arrivare prima della richiesta: anche se la scrittura fallisce si legge.
        @fwrite($stream, $line . "\n");
        $reply = $this->readLine($stream, microtime(true) + $seconds);
        fclose($stream);

        if ($reply === null) {
            return new Result(Status::Unreachable);
        }
        $result = self::parse($reply);

        return in_array($result->status, [Status::Ok, Status::Purged], true) && $result->status !== $success
            ? new Result(Status::InvalidResponse)
            : $result;
    }

    /**
     * Una riga entro la scadenza, che vale per tutta la lettura e non per ogni pezzo.
     *
     * @param resource $stream
     */
    private function readLine($stream, float $deadline): ?string
    {
        $data = '';
        while (!str_contains($data, "\n") && strlen($data) <= self::MAX_REPLY) {
            $left = $deadline - microtime(true);
            if ($left <= 0) {
                return null;
            }
            $read  = [$stream];
            $write = $except = null;
            $ready = @stream_select($read, $write, $except, (int) $left, (int) (fmod($left, 1) * 1_000_000));
            if ($ready === false) {
                return null;
            }
            if ($ready === 0) {
                continue;
            }
            $chunk = @fread($stream, 8192);
            if ($chunk === false || $chunk === '') {
                return null;
            }
            $data .= $chunk;
        }

        return $data;
    }

    private static function parse(string $line): Result
    {
        $invalid = new Result(Status::InvalidResponse);
        if (strlen($line) > self::MAX_REPLY || !str_ends_with($line, "\n")) {
            return $invalid;
        }
        $data = json_decode($line, true, 8);
        if (!is_array($data) || ($data['v'] ?? null) !== self::PROTOCOL_VERSION) {
            return $invalid;
        }

        switch ($data['status'] ?? null) {
            case 'ok':
                $domains = $data['domains'] ?? null;
                return is_array($domains) && array_is_list($domains) && array_filter($domains, is_string(...)) === $domains
                    ? new Result(Status::Ok, $domains)
                    : $invalid;
            case 'purged':
                return new Result(Status::Purged);
            case 'retry_later':
                $seconds = $data['retry_after'] ?? null;
                return is_int($seconds) && $seconds >= 1 && $seconds <= 3600
                    ? new Result(Status::RetryLater, retryAfter: $seconds)
                    : $invalid;
            case 'error':
                $status = Status::fromErrorCode($data['code'] ?? null);
                return $status === null ? $invalid : new Result($status);
            default:
                return $invalid;
        }
    }
}
