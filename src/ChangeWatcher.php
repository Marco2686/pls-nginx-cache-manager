<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager;

/**
 * Traduce gli hook di WordPress negli eventi del plugin. Gli argomenti sono `mixed`: un plugin che
 * lancia un hook con valori insoliti non deve far fallire il salvataggio.
 */
final class ChangeWatcher
{
    /** Contenuti senza una pagina loro, ma che compaiono dentro le altre. */
    private const array EMBEDDED_TYPES = ['wp_block', 'wp_navigation', 'wp_template', 'wp_template_part', 'wp_global_styles'];

    public function __construct(private readonly AutoPurger $autoPurger)
    {
    }

    public function register(): void
    {
        add_action('transition_post_status', [$this, 'onStatusChange'], 10, 3);
        add_action('before_delete_post', [$this, 'onDelete'], 10, 2);
        foreach (['created_term', 'edited_term', 'delete_term'] as $hook) {
            add_action($hook, [$this, 'onTerm'], 10, 3);
        }
        add_action('wp_update_nav_menu', fn () => $this->autoPurger->mark(Event::MenuChanged));
        add_action('wp_delete_nav_menu', fn () => $this->autoPurger->mark(Event::MenuChanged));
        add_action('customize_save_after', fn () => $this->autoPurger->mark(Event::ThemeSettings));
        add_action('switch_theme', fn () => $this->autoPurger->mark(Event::ThemeSwitched));
        add_action('updated_option', [$this, 'onOption']);
        add_action('added_option', [$this, 'onOption']);
        add_action('upgrader_process_complete', [$this, 'onUpgrade'], 10, 2);
    }

    public function onStatusChange(mixed $new, mixed $old, mixed $post): void
    {
        if (!$post instanceof \WP_Post || !self::isShown($post)) {
            return;
        }
        $event = match ([is_post_status_viewable($old), is_post_status_viewable($new)]) {
            [false, true]  => Event::ContentPublished,
            [true, true]   => Event::ContentUpdated,
            [true, false]  => Event::ContentRemoved,
            [false, false] => null,
        };
        if ($event !== null) {
            $this->autoPurger->mark($event, $post);
        }
    }

    public function onDelete(mixed $id, mixed $post = null): void
    {
        if ($post instanceof \WP_Post && self::isShown($post) && is_post_status_viewable($post->post_status)) {
            $this->autoPurger->mark(Event::ContentRemoved, $post);
        }
    }

    public function onTerm(mixed $id, mixed $taxonomyId = null, mixed $name = null): void
    {
        $taxonomy = is_string($name) ? get_taxonomy($name) : false;
        // Non basta publicly_queryable: una tassonomia senza archivio può comparire nelle pagine.
        if ($taxonomy !== false && ($taxonomy->public || $taxonomy->publicly_queryable)) {
            $this->autoPurger->mark(Event::TermsChanged);
        }
    }

    /** YOOtheme non ha un hook di salvataggio: si riconosce dalle opzioni che scrive. */
    public function onOption(mixed $name): void
    {
        $name  = (string) (is_scalar($name) ? $name : '');
        $event = match (true) {
            $name === 'yootheme' => Event::YoothemeTemplates,
            $name === 'sidebars_widgets', str_starts_with($name, 'widget_') => Event::WidgetsChanged,
            str_starts_with($name, 'theme_mods_') => Event::ThemeSettings,
            default => null,
        };
        if ($event !== null) {
            $this->autoPurger->mark($event);
        }
    }

    public function onUpgrade(mixed $upgrader, mixed $details = []): void
    {
        $event = match (is_array($details) ? $details['type'] ?? '' : '') {
            'core', 'translation' => Event::CoreUpdated,
            'plugin'              => Event::PluginsUpdated,
            'theme'               => Event::ThemesUpdated,
            default               => null,
        };
        if ($event !== null) {
            $this->autoPurger->mark($event);
        }
    }

    private static function isShown(\WP_Post $post): bool
    {
        return in_array($post->post_type, self::EMBEDDED_TYPES, true) || is_post_type_viewable($post->post_type);
    }
}
