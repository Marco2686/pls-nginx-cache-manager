<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use PLS\NginxCacheManager\Admin\PurgeButton;
use PLS\NginxCacheManager\Admin\SettingsPage;
use PLS\NginxCacheManager\Plugin;
use PLS\NginxCacheManager\Purger;
use PLS\NginxCacheManager\SocketClient;
use PLS\NginxCacheManager\Status;
use PLS\NginxCacheManager\Store;

final class PluginTest extends TestCase
{
    private const string ONE    = '{"v":1,"status":"ok","domains":["example.com"]}';
    private const string TWO    = '{"v":1,"status":"ok","domains":["example.com","shop.example.com"]}';
    private const string PURGED = '{"v":1,"status":"purged"}';

    private ?FakeService $service = null;

    protected function setUp(): void
    {
        FakeWp::reset();
    }

    protected function tearDown(): void
    {
        $this->service?->stop();
    }

    private function client(string ...$replies): SocketClient
    {
        $this->service = new FakeService(array_values($replies));

        return new SocketClient($this->service->path, 1.0, 1.0, 1.0);
    }

    private function click(SocketClient $client): Stopped
    {
        return $this->stopped((new PurgeButton(new Purger($client, new Store())))->handle(...));
    }

    private function stopped(callable $action): Stopped
    {
        try {
            $action();
        } catch (Stopped $stopped) {
            return $stopped;
        }
        self::fail('la richiesta doveva fermarsi');
    }

    public function testEditorPurgesTheOnlyEnabledDomain(): void
    {
        FakeWp::$capabilities = ['edit_others_posts'];
        $reply = $this->click($this->client(self::ONE, self::PURGED));
        self::assertSame('success', $reply->kind);
        self::assertSame('Cache svuotata.', $reply->data['message']);
        self::assertSame('example.com', $this->service?->requests()[1]['domain'] ?? null);
        self::assertSame('purged', (new Store())->log()[0]['status']);
    }

    public function testRefusedRequestsNeverReachTheService(): void
    {
        $client = $this->client(self::ONE);
        self::assertSame(403, $this->click($client)->getCode(), 'senza permesso');

        FakeWp::$capabilities = ['edit_others_posts'];
        FakeWp::$nonceValid   = false;
        self::assertSame(403, $this->click($client)->getCode(), 'senza nonce');

        FakeWp::$nonceValid = true;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        self::assertSame(405, $this->click($client)->getCode(), 'in GET');

        self::assertSame([], $this->service?->requests());
        self::assertSame([], (new Store())->log());
    }

    public function testRetryLaterTellsHowLong(): void
    {
        FakeWp::$capabilities = ['edit_others_posts'];
        (new Store())->saveDomain('example.com');
        $reply = $this->click($this->client('{"v":1,"status":"retry_later","retry_after":8}'));
        self::assertSame('error', $reply->kind);
        self::assertSame('Riprova fra 8 secondi.', $reply->data['message']);
    }

    public function testWithMoreDomainsNothingIsPurgedUntilOneIsChosen(): void
    {
        $result = (new Purger($this->client(self::TWO), new Store()))->purgeNow(Purger::REASON_MANUAL);
        self::assertSame(Status::DomainNotChosen, $result->status);
        self::assertCount(1, $this->service?->requests() ?? []);
    }

    public function testSettingsAcceptOnlyAnEnabledDomain(): void
    {
        $page = new SettingsPage($this->client(self::TWO, self::TWO), new Store());
        self::assertSame(403, $this->stopped($page->save(...))->getCode(), 'editor');

        FakeWp::$capabilities = ['manage_options'];
        $_POST['domain'] = 'altro.com';
        self::assertStringContainsString('saved=0', $this->stopped($page->save(...))->data['url']);
        self::assertSame('', (new Store())->domain());

        $_POST['domain'] = 'shop.example.com';
        self::assertStringContainsString('saved=1', $this->stopped($page->save(...))->data['url']);
        self::assertSame('shop.example.com', (new Store())->domain());
    }

    public function testSettingsPageStates(): void
    {
        $page = new SettingsPage($this->client(self::ONE, self::TWO, self::ONE), new Store());
        self::assertSame('', $this->render($page), 'editor');

        FakeWp::$capabilities = ['manage_options'];
        $html = $this->render($page);
        self::assertStringContainsString('Nessuno svuotamento ancora.', $html);
        self::assertStringNotContainsString('<select', $html);

        (new Store())->addToLog('<script>', Status::CommandFailed);
        $html = $this->render($page);
        self::assertStringContainsString('<select', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);

        // Una scelta non più valida deve potersi correggere anche con un dominio solo.
        (new Store())->saveDomain('vecchio.com');
        self::assertStringContainsString('<select', $this->render($page));
        // Servizio spento: la pagina resta utilizzabile.
        $this->service?->stop();
        $this->service = null;
        self::assertStringContainsString('non risponde', $this->render($page));
    }

    private function render(SettingsPage $page): string
    {
        ob_start();
        $page->render();

        return (string) ob_get_clean();
    }

    public function testLogKeepsTheLastTwenty(): void
    {
        $store = new Store();
        for ($i = 0; $i < 25; $i++) {
            $store->addToLog((string) $i, Status::Purged);
        }
        self::assertCount(20, $store->log());
        self::assertSame('24', $store->log()[0]['reason']);
    }

    public function testVisitorsHaveNoAction(): void
    {
        (new Plugin())->register();
        self::assertArrayHasKey('wp_ajax_pls_ncm_purge', FakeWp::$hooks);
        self::assertArrayNotHasKey('wp_ajax_nopriv_pls_ncm_purge', FakeWp::$hooks);
    }

    public function testUninstallLeavesNothing(): void
    {
        $store = new Store();
        $store->saveDomain('example.com');
        $store->addToLog('manual', Status::Purged);
        define('WP_UNINSTALL_PLUGIN', 'x');
        require dirname(__DIR__) . '/uninstall.php';
        self::assertSame([], FakeWp::$options);
    }
}
