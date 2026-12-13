<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use PLS\NginxCacheManager\SocketClient;
use PLS\NginxCacheManager\Status;

final class SocketClientTest extends TestCase
{
    private ?FakeService $service = null;

    protected function tearDown(): void
    {
        $this->service?->stop();
    }

    private function client(string ...$replies): SocketClient
    {
        $this->service = new FakeService(array_values($replies));

        return new SocketClient($this->service->path, 1.0, 0.5, 0.5);
    }

    public function testSharedReplyExamples(): void
    {
        $examples = json_decode((string) file_get_contents(__DIR__ . '/protocol-examples.json'), true)['replies'];
        $client   = $this->client(...array_column($examples, 'line'));
        foreach ($examples as $example) {
            $result = $example['expect'] === 'ok' || str_contains($example['line'], '"ok"')
                ? $client->check()
                : $client->purge('example.com');
            self::assertSame($example['expect'], $result->status->value, $example['line']);
        }
    }

    public function testRequestsMatchTheSharedExamples(): void
    {
        $client = $this->client('{"v":1,"status":"ok","domains":["example.com"]}', '{"v":1,"status":"purged"}');
        self::assertSame(['example.com'], $client->check()->domains);
        $client->purge('example.com');
        self::assertSame([
            ['v' => 1, 'action' => 'check'],
            ['v' => 1, 'action' => 'purge', 'domain' => 'example.com'],
        ], $this->service?->requests());
    }

    public function testASuccessForAnotherActionIsNotASuccess(): void
    {
        $client = $this->client('{"v":1,"status":"ok","domains":[]}');
        self::assertSame(Status::InvalidResponse, $client->purge('example.com')->status);
    }

    public function testMissingSocket(): void
    {
        self::assertSame(Status::Unreachable, (new SocketClient('/tmp/non-esiste'))->check()->status);
    }

    public function testSilentSlowAndClosedServicesNeverBlockTheSite(): void
    {
        foreach ([FakeService::SILENT, FakeService::DRIP, FakeService::CLOSE] as $behaviour) {
            $client  = $this->client($behaviour);
            $started = microtime(true);
            self::assertSame(Status::Unreachable, $client->check()->status, $behaviour);
            self::assertLessThan(0.9, microtime(true) - $started, $behaviour);
            $this->service?->stop();
            $this->service = null;
        }
    }

    public function testRefusalSentBeforeReadingIsUnderstood(): void
    {
        self::assertSame(Status::NotAllowed, $this->client(FakeService::EARLY)->purge('example.com')->status);
    }

    public function testEndlessReplyIsRefused(): void
    {
        self::assertSame(Status::InvalidResponse, $this->client(str_repeat('a', 200_000))->check()->status);
    }
}
