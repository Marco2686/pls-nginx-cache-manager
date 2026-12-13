<?php

declare(strict_types=1);

/**
 * Un servizio finto su un vero socket Unix, in un altro processo. Ogni elemento di $replies
 * risponde a una connessione: la riga da mandare, o uno dei comportamenti qui sotto.
 */
final class FakeService
{
    public const string SILENT = '@silent';
    public const string CLOSE  = '@close';
    public const string DRIP   = '@drip';
    /** Risponde e chiude senza leggere, come il servizio con un sito non abilitato. */
    public const string EARLY  = '@early';

    public readonly string $path;
    private readonly string $received;
    /** @var resource */
    private $process;

    /** @param list<string> $replies */
    public function __construct(array $replies)
    {
        $this->path = '/tmp/pls-' . bin2hex(random_bytes(6));
        $this->received = $this->path . '.log';
        // In un file: su Linux un argomento non può superare 128 KB.
        file_put_contents($this->path . '.json', json_encode($replies));
        $process = proc_open(
            [PHP_BINARY, __FILE__, $this->path, $this->received, $this->path . '.json'],
            [],
            $pipes
        );
        assert(is_resource($process));
        $this->process = $process;
        for ($i = 0; $i < 200 && !file_exists($this->path); $i++) {
            usleep(10_000);
        }
    }

    /** @return list<array<string, mixed>> */
    public function requests(): array
    {
        $lines = is_file($this->received) ? file($this->received, FILE_IGNORE_NEW_LINES) : [];

        return array_map(static fn (string $line): array => json_decode($line, true), $lines ?: []);
    }

    public function stop(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
        @unlink($this->path);
        @unlink($this->received);
        @unlink($this->path . '.json');
    }

    /** @param list<string> $replies */
    public static function serve(string $path, string $log, array $replies): void
    {
        $server = stream_socket_server('unix://' . $path);
        assert(is_resource($server));
        foreach ($replies as $reply) {
            $client = stream_socket_accept($server, 30);
            if ($client === false) {
                return;
            }
            if ($reply !== self::EARLY) {
                file_put_contents($log, fgets($client), FILE_APPEND);
            }
            match ($reply) {
                self::SILENT => sleep(5),
                self::CLOSE  => null,
                self::EARLY  => fwrite($client, '{"v":1,"status":"error","code":"not_allowed"}' . "\n"),
                self::DRIP   => self::drip($client),
                default      => @fwrite($client, $reply . "\n"),
            };
            fclose($client);
        }
    }

    /** @param resource $client */
    private static function drip($client): void
    {
        for ($i = 0; $i < 50; $i++) {
            @fwrite($client, 'x');
            usleep(100_000);
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['argv'][0]) === __FILE__) {
    FakeService::serve($_SERVER['argv'][1], $_SERVER['argv'][2], json_decode((string) file_get_contents($_SERVER['argv'][3]), true));
}
