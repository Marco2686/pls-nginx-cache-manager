<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use PLS\NginxCacheManager\Admin\FailureNotice;
use PLS\NginxCacheManager\AutoPurger;
use PLS\NginxCacheManager\ChangeWatcher;
use PLS\NginxCacheManager\Event;
use PLS\NginxCacheManager\Pending;
use PLS\NginxCacheManager\Purger;
use PLS\NginxCacheManager\SocketClient;
use PLS\NginxCacheManager\Store;

final class AutoPurgeTest extends TestCase
{
    private const string PURGED = '{"v":1,"status":"purged"}';
    private const string RETRY  = '{"v":1,"status":"retry_later","retry_after":1}';
    private const string LONG   = '{"v":1,"status":"retry_later","retry_after":300}';
    private const string FAILED = '{"v":1,"status":"error","code":"command_failed"}';

    private ?FakeService $service = null;
    private Store $store;

    protected function setUp(): void
    {
        FakeWp::reset();
        $this->store = new Store();
        $this->store->saveDomain('example.com');
    }

    protected function tearDown(): void
    {
        $this->service?->stop();
    }

    private function auto(string ...$replies): AutoPurger
    {
        $this->service = new FakeService(array_values($replies));
        $auto = new AutoPurger(
            new Purger(new SocketClient($this->service->path, 1.0, 1.0, 1.0), $this->store),
            $this->store
        );
        (new ChangeWatcher($auto))->register();

        return $auto;
    }

    /** Il motivo scritto nell'elenco dopo aver lanciato un hook, o null se non si svuota. */
    private function reasonAfter(string $hook, mixed ...$args): ?string
    {
        FakeWp::$hooks = [];
        FakeWp::$options['pls_ncm_log'] = [];
        $this->store->clearPending();
        $auto = new AutoPurger(new Purger(new SocketClient('/nonexistent'), $this->store), $this->store);
        (new ChangeWatcher($auto))->register();
        do_action($hook, ...$args);
        $auto->runAtEnd();

        return $this->store->log()[0]['reason'] ?? null;
    }

    public function testEveryHookGivesItsEvent(): void
    {
        $post   = new WP_Post();
        $hidden = new WP_Post('acf-field');
        $cases  = [
            [Event::ContentPublished, 'transition_post_status', 'publish', 'future', $post],
            [Event::ContentUpdated, 'transition_post_status', 'publish', 'publish', $post],
            [Event::ContentRemoved, 'transition_post_status', 'trash', 'publish', $post],
            [Event::ContentUpdated, 'transition_post_status', 'publish', 'publish', new WP_Post('wp_block')],
            [null, 'transition_post_status', 'draft', 'draft', $post],
            [null, 'transition_post_status', 'publish', 'publish', $hidden],
            [null, 'transition_post_status', 'publish', 'publish', null],
            [Event::ContentRemoved, 'before_delete_post', 1, $post],
            [null, 'before_delete_post', 1, new WP_Post('post', 'trash')],
            [Event::TermsChanged, 'created_term', 1, 1, 'category'],
            [Event::TermsChanged, 'edited_term', 1, 1, 'senza_archivio'],
            [null, 'delete_term', 1, 1, 'interna'],
            [Event::MenuChanged, 'wp_update_nav_menu', 1],
            [Event::MenuChanged, 'wp_delete_nav_menu', 1],
            [Event::WidgetsChanged, 'updated_option', 'widget_text', 1, 2],
            [Event::WidgetsChanged, 'updated_option', 'sidebars_widgets', 1, 2],
            [Event::ThemeSettings, 'updated_option', 'theme_mods_ortodossia', 1, 2],
            [Event::ThemeSettings, 'customize_save_after', null],
            [Event::YoothemeTemplates, 'added_option', 'yootheme', '{}'],
            [null, 'updated_option', '_transient_x', 1, 2],
            [Event::ThemeSwitched, 'switch_theme', 'x'],
            [Event::CoreUpdated, 'upgrader_process_complete', null, ['type' => 'core']],
            [Event::PluginsUpdated, 'upgrader_process_complete', null, ['type' => 'plugin']],
            [Event::ThemesUpdated, 'upgrader_process_complete', null, ['type' => 'theme']],
            [null, 'upgrader_process_complete', null, null],
        ];
        foreach ($cases as $case) {
            $event = array_shift($case);
            self::assertSame($event?->value, $this->reasonAfter(...$case), (string) json_encode($case));
        }
    }

    public function testOnlyTheChosenHooksPurge(): void
    {
        $this->store->saveAutomatic(true, ['menu_changed']);
        self::assertSame('menu_changed', $this->reasonAfter('wp_update_nav_menu', 1));
        self::assertSame(null, $this->reasonAfter('switch_theme', 'x'));

        $this->store->saveAutomatic(false, ['menu_changed']);
        self::assertSame(null, $this->reasonAfter('wp_update_nav_menu', 1));

        $this->store->saveAutomatic(true, ['menu_changed']);
        FakeWp::$filter = false;
        self::assertSame(null, $this->reasonAfter('wp_update_nav_menu', 1), 'filtro');
    }

    public function testManyChangesGiveOnePurge(): void
    {
        $auto = $this->auto(self::PURGED, self::PURGED);
        for ($i = 0; $i < 20; $i++) {
            do_action('transition_post_status', 'publish', 'publish', new WP_Post());
        }
        self::assertSame([], $this->service?->requests(), 'niente prima della fine');
        $auto->runAtEnd();
        $auto->runAtEnd();
        self::assertCount(1, $this->service?->requests() ?? []);
        self::assertSame(null, $this->store->pending());
    }

    public function testTooSoonWaitsAndTriesAgain(): void
    {
        $this->auto(self::RETRY, self::RETRY, self::PURGED)->purgeForChange('x');
        self::assertCount(3, $this->service?->requests() ?? []);
        self::assertSame(null, $this->store->pending());
    }

    public function testTooSoonForLongIsLeftToTheCron(): void
    {
        $start = microtime(true);
        $this->auto(self::LONG)->purgeForChange('x');
        self::assertLessThan(1.0, microtime(true) - $start);
        self::assertSame(0, $this->store->pending()?->attempts);
        self::assertArrayHasKey(AutoPurger::RETRY_HOOK, FakeWp::$cron);
    }

    public function testOnlyOneRequestWaits(): void
    {
        $now = microtime(true);
        $this->store->savePending(new Pending('altro', $now, $now, 0, $now + 5));
        $this->auto(self::PURGED)->purgeForChange('x');
        self::assertSame([], $this->service?->requests());
        self::assertSame(true, $this->store->pending()?->requestedAt > $now, 'la modifica nuova è compresa');
    }

    public function testChangeDuringAPurgeStaysPending(): void
    {
        $started = microtime(true);
        $this->store->savePending(new Pending('b', $started + 0.5, $started + 0.5));
        $this->store->savePurgedAt($started);
        self::assertSame('b', $this->store->pending()?->reason);
        $this->store->savePurgedAt($started + 1);
        self::assertSame(null, $this->store->pending());
    }

    public function testFailuresStopAfterFiveAndWarn(): void
    {
        FakeWp::$capabilities = ['edit_others_posts'];
        $auto   = $this->auto(...array_fill(0, 6, self::FAILED), ...[self::PURGED]);
        $notice = new FailureNotice($auto);
        $auto->purgeForChange('menu_changed');
        for ($i = 1; $i <= 5; $i++) {
            self::assertSame('', $this->output($notice->render(...)));
            self::assertArrayHasKey(AutoPurger::RETRY_HOOK, FakeWp::$cron);
            FakeWp::$cron = [];
            $this->endPause();
            $auto->retry();
            $auto->runAtEnd();
        }
        self::assertArrayNotHasKey(AutoPurger::RETRY_HOOK, FakeWp::$cron);
        self::assertStringContainsString('notice-error', $this->output($notice->render(...)));
        self::assertSame('menu_changed', $this->store->log()[0]['reason']);

        // Il pulsante a mano toglie attesa e avviso.
        (new Purger(new SocketClient($this->service->path ?? ''), $this->store))->purgeNow(Purger::REASON_MANUAL);
        self::assertSame('', $this->output($notice->render(...)));
    }

    public function testManySavesDoNotUseUpTheAttempts(): void
    {
        $auto = $this->auto(self::FAILED, self::FAILED);
        for ($i = 0; $i < 10; $i++) {
            $auto->purgeForChange('x');
        }
        self::assertCount(1, $this->service?->requests() ?? [], 'dopo un errore si lascia al cron');
        $this->endPause();
        $auto->purgeForChange('x');
        self::assertSame(0, $this->store->pending()?->attempts);
        self::assertArrayHasKey(AutoPurger::RETRY_HOOK, FakeWp::$cron);
    }

    public function testTheChangeIsWrittenBeforeAsking(): void
    {
        $seen = null;
        FakeWp::$onOption = function (string $name) use (&$seen): void {
            // L'elenco si scrive dopo la risposta: prima deve esserci già l'attesa.
            $seen ??= $name;
        };
        $this->auto(self::PURGED)->purgeForChange('x');
        self::assertSame(Store::PENDING, $seen);
        self::assertSame(null, $this->store->pending());
    }

    /** In un processo suo: qui le classi sono già tutte caricate. */
    public function testRunsLastAndWithTheClassesAlreadyLoaded(): void
    {
        $code = 'require ' . var_export(__DIR__ . '/bootstrap.php', true) . ';'
            . 'FakeWp::reset(); $p = new PLS\NginxCacheManager\Plugin(); $p->register();'
            . 'register_shutdown_function(function () {'
            . '  do_action("shutdown");'
            . '  register_shutdown_function(function () { echo (new PLS\NginxCacheManager\Store())->log()[0]["reason"] ?? "niente"; });'
            . '});'
            . 'register_shutdown_function(function () { echo "altri,"; });'
            . 'foreach (spl_autoload_functions() as $f) { spl_autoload_unregister($f); }'
            . 'do_action("switch_theme", "x");';
        $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output  = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        proc_close($process);
        self::assertSame('altri,theme_switched', $output);
    }

    public function testWarnsWhenTheCronIsStopped(): void
    {
        $old = microtime(true) - 1801;
        $this->store->savePending(new Pending('x', $old, $old));
        self::assertSame(true, $this->auto()->isStuck());
    }

    public function testSwitchingOffForgetsWhatIsPending(): void
    {
        $now = microtime(true);
        $this->store->savePending(new Pending('x', $now, $now));
        FakeWp::$cron[AutoPurger::RETRY_HOOK] = 1;
        $this->store->saveAutomatic(false, []);
        $this->auto()->syncSchedule();
        self::assertSame(null, $this->store->pending());
        self::assertSame([], FakeWp::$cron);
    }

    public function testNightIsPlannedAfterMidnight(): void
    {
        $this->store->saveAutomatic(true, ['nightly']);
        $auto = $this->auto(self::PURGED);
        $auto->syncSchedule();
        $at = (new DateTimeImmutable('@' . FakeWp::$cron[AutoPurger::NIGHT_HOOK]))->setTimezone(wp_timezone());
        self::assertSame('00:05', $at->format('H:i'));
        self::assertSame(true, $at->getTimestamp() > time() && $at->getTimestamp() <= time() + 90000);

        FakeWp::$cron = [];
        $auto->night();
        $auto->runAtEnd();
        self::assertSame('nightly', $this->store->log()[0]['reason']);
        self::assertArrayHasKey(AutoPurger::NIGHT_HOOK, FakeWp::$cron);
    }

    public function testOtherPluginsCanAsk(): void
    {
        $auto = $this->auto(self::PURGED);
        $auto->request('listino <b>nuovo</b>');
        $auto->runAtEnd();
        self::assertSame('listino nuovo', $this->store->log()[0]['reason']);
    }

    private function endPause(): void
    {
        $now = $this->store->pending();
        $this->store->savePending(new Pending($now->reason ?? '', $now->requestedAt ?? 0.0, $now->firstRequestedAt ?? 0.0, $now->attempts ?? 0));
    }

    private function output(callable $render): string
    {
        ob_start();
        $render();

        return (string) ob_get_clean();
    }
}
