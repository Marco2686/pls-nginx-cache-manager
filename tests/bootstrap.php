<?php

// WordPress finto quanto basta: opzioni, utente e permessi, risposte come eccezioni. Come in quello
// vero, opzioni e cron si leggono una volta e poi dalla copia in memoria, finché non si cancella.

declare(strict_types=1);

const ABSPATH = __DIR__;

/** Dove WordPress si fermerebbe con exit. */
final class Stopped extends Exception
{
    /** @param array<string, mixed> $data */
    public function __construct(public readonly string $kind, public readonly array $data = [], int $code = 200)
    {
        parent::__construct($kind, $code);
    }
}

final class FakeWp
{
    /** @var array<string, mixed> */
    public static array $options = [];
    /** @var list<string> */
    public static array $capabilities = [];
    public static bool $nonceValid = true;
    /** @var array<string, list<callable>> */
    public static array $hooks = [];
    /** @var array<string, int> */
    public static array $cron = [];
    /** @var array<int, WP_Post> */
    public static array $posts = [];
    public static ?Closure $onOption = null;
    /** @var array<string, mixed> copie in memoria delle opzioni; null: cercata e non trovata */
    public static array $seen = [];
    /** @var array<string, int>|null copia in memoria del cron, dentro alloptions */
    public static ?array $seenCron = null;

    /** Una richiesta nuova non ha copie in memoria. */
    public static function newRequest(): void
    {
        self::$seen = [];
        self::$seenCron = null;
    }

    public static function reset(): void
    {
        self::newRequest();
        self::$options = [];
        self::$capabilities = [];
        self::$nonceValid = true;
        self::$hooks = [];
        self::$cron = [];
        self::$posts = [];
        self::$onOption = null;
        $_POST = $_GET = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
    }
}

function get_option(string $name, mixed $default = false): mixed
{
    if (!array_key_exists($name, FakeWp::$seen)) {
        FakeWp::$seen[$name] = FakeWp::$options[$name] ?? null;
    }

    return FakeWp::$seen[$name] ?? $default;
}
function update_option(string $name, mixed $value, ?bool $autoload = null): bool
{
    FakeWp::$options[$name] = FakeWp::$seen[$name] = $value;
    (FakeWp::$onOption ?? static fn () => null)($name);

    return true;
}
function delete_option(string $name): bool { unset(FakeWp::$options[$name]); FakeWp::$seen[$name] = null; return true; }
function add_action(string $hook, callable $callback, int $priority = 10, int $args = 1): bool { FakeWp::$hooks[$hook][] = $callback; return true; }
function do_action(string $hook, mixed ...$args): void { foreach (FakeWp::$hooks[$hook] ?? [] as $callback) { $callback(...$args); } }
function wp_cache_delete(string $key, string $group = ''): bool
{
    if ($key === 'alloptions') {
        FakeWp::$seenCron = null;
    } elseif (isset(FakeWp::$seen[$key])) {
        // Un'opzione cercata e non trovata resta in «notoptions».
        unset(FakeWp::$seen[$key]);
    }

    return true;
}
function wp_cache_get(string $key, string $group = ''): mixed
{
    return $key === 'notoptions' ? array_fill_keys(array_keys(FakeWp::$seen, null, true), true) : false;
}
/** @param array<string, true> $value */
function wp_cache_set(string $key, array $value, string $group = ''): bool
{
    FakeWp::$seen = array_filter(FakeWp::$seen, static fn (mixed $seen, string $name): bool => $seen !== null || isset($value[$name]), ARRAY_FILTER_USE_BOTH);

    return true;
}
function wp_next_scheduled(string $hook): int|false { return (FakeWp::$seenCron ??= FakeWp::$cron)[$hook] ?? false; }
function wp_schedule_single_event(int $time, string $hook): bool
{
    FakeWp::$cron = FakeWp::$seenCron = [...(FakeWp::$seenCron ?? FakeWp::$cron), $hook => $time];

    return true;
}
function wp_clear_scheduled_hook(string $hook): int
{
    FakeWp::$cron = FakeWp::$seenCron = array_diff_key(FakeWp::$seenCron ?? FakeWp::$cron, [$hook => 0]);

    return 0;
}
function wp_timezone(): DateTimeZone { return new DateTimeZone('Europe/Rome'); }
function wp_doing_ajax(): bool { return false; }
function wp_doing_cron(): bool { return false; }
final class WP_Post { public function __construct(public string $post_type = 'post', public string $post_status = 'publish', public int $ID = 1) {} }
function get_post(int $id): ?WP_Post { return $id === 0 ? new WP_Post() : FakeWp::$posts[$id] ?? null; }
function plugin_basename(string $file): string { return basename(dirname($file)) . '/' . basename($file); }
function is_post_status_viewable(mixed $status): bool { return $status === 'publish'; }
function is_post_type_viewable(string $type): bool { return in_array($type, ['post', 'page', 'attachment'], true); }
function get_taxonomy(string $name): object|false
{
    return match ($name) {
        'category' => (object) ['public' => true, 'publicly_queryable' => true],
        'senza_archivio' => (object) ['public' => true, 'publicly_queryable' => false],
        'interna' => (object) ['public' => false, 'publicly_queryable' => false],
        default => false,
    };
}
function current_user_can(string $capability, int ...$args): bool { return in_array($capability, FakeWp::$capabilities, true); }
function check_ajax_referer(string $action, string $key, bool $stop): int|false { return FakeWp::$nonceValid ? 1 : false; }
function check_admin_referer(string $action): int { return FakeWp::$nonceValid ? 1 : throw new Stopped('nonce', code: 403); }
function wp_send_json_success(mixed $data): never { throw new Stopped('success', $data); }
function wp_send_json_error(mixed $data, int $code = 200): never { throw new Stopped('error', $data, $code); }
/** @param array<string, mixed> $args */
function wp_die(string $message, string $title = '', array $args = []): never { throw new Stopped('die', code: $args['response'] ?? 500); }
function wp_safe_redirect(string $url): never { throw new Stopped('redirect', ['url' => $url]); }
/** @param array<string, string> $args */
function add_query_arg(array $args, string $url): string { return $url . '?' . http_build_query($args); }
function admin_url(string $path): string { return 'https://example.com/wp-admin/' . $path; }
function wp_unslash(string $value): string { return stripslashes($value); }
function sanitize_text_field(string $value): string { return trim(strip_tags($value)); }
function __(string $text, string $domain = ''): string { return $text; }
function _n(string $one, string $many, int $n, string $domain = ''): string { return $n === 1 ? $one : $many; }
function esc_html(string $text): string { return htmlspecialchars($text, ENT_QUOTES); }
function esc_attr(string $text): string { return htmlspecialchars($text, ENT_QUOTES); }
function esc_url(string $url): string { return htmlspecialchars($url, ENT_QUOTES); }
function esc_html__(string $text, string $domain = ''): string { return esc_html($text); }
function esc_html_e(string $text, string $domain = ''): void { echo esc_html($text); }
function selected(mixed $a, mixed $b): void { echo $a === $b ? ' selected' : ''; }
function checked(mixed $a): void { echo $a === true ? ' checked' : ''; }
function wp_nonce_field(string $action): void { echo '<input name="_wpnonce">'; }
function submit_button(string $text): void { echo '<button>' . esc_html($text) . '</button>'; }
function wp_date(string $format, int $time): string { return gmdate($format, $time); }

spl_autoload_register(static function (string $class): void {
    $file = dirname(__DIR__) . '/src/' . str_replace(['PLS\\NginxCacheManager\\', '\\'], ['', '/'], $class) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
require __DIR__ . '/FakeService.php';
