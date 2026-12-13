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

    /** Campi che WordPress scrive da solo: chi apre l'editor o una pagina non cambia il sito. */
    private const array SERVICE_FIELDS = ['_edit_lock', '_edit_last', '_encloseme', '_pingme', '_wp_old_slug', '_wp_old_date'];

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
        foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hook) {
            add_action($hook, [$this, 'onPostField'], 10, 3);
        }
        add_action('added_term_meta', [$this, 'onTermField'], 10, 3);
        add_action('updated_term_meta', [$this, 'onTermField'], 10, 3);
        add_action('attachment_updated', fn () => $this->autoPurger->mark(Event::MediaChanged));
        add_action('delete_attachment', fn () => $this->autoPurger->mark(Event::MediaChanged));
        add_action('wp_update_nav_menu_item', [$this, 'onMenuItem']);
        add_action('wp_update_nav_menu', fn () => $this->autoPurger->mark(Event::MenuChanged));
        add_action('wp_delete_nav_menu', fn () => $this->autoPurger->mark(Event::MenuChanged));
        add_action('customize_save_after', fn () => $this->autoPurger->mark(Event::ThemeSettings));
        add_action('switch_theme', fn () => $this->autoPurger->mark(Event::ThemeSwitched));
        add_action('updated_option', [$this, 'onOption']);
        add_action('added_option', [$this, 'onOption']);
        add_action('upgrader_process_complete', [$this, 'onUpgrade'], 10, 2);
        add_action('activated_plugin', [$this, 'onPluginToggle']);
        add_action('deactivated_plugin', [$this, 'onPluginToggle']);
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
            $this->autoPurger->mark($event);
        }
    }

    public function onDelete(mixed $id, mixed $post = null): void
    {
        if ($post instanceof \WP_Post && self::isShown($post) && is_post_status_viewable($post->post_status)) {
            $this->autoPurger->mark(Event::ContentRemoved);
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

    /**
     * I campi dei contenuti li scrivono anche i visitatori, per esempio con un contatore di visite:
     * conta solo chi può modificare quel contenuto, e solo quando invia qualcosa.
     */
    public function onPostField(mixed $ids, mixed $postId = null, mixed $field = null): void
    {
        if (
            !is_string($field)
            || in_array($field, self::SERVICE_FIELDS, true)
            || str_starts_with($field, '_oembed_')
            || in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)
            || !$this->autoPurger->wants(Event::CustomFields)
        ) {
            return;
        }
        // Con 0, usato quando un campo si toglie da tutti i contenuti, get_post() darebbe quello in corso.
        $post = is_numeric($postId) && (int) $postId > 0 ? get_post((int) $postId) : null;
        if (
            $post instanceof \WP_Post
            && self::isShown($post)
            // Lo stato scritto nel contenuto: quello di get_post_status() vale «pubblicato» per ogni file caricato.
            && is_post_status_viewable($post->post_status)
            && current_user_can('edit_post', $post->ID)
        ) {
            $this->autoPurger->mark(Event::CustomFields);
        }
    }

    /** Le traduzioni delle stringhe di Polylang: il suo hook non parte quando le scrive un altro plugin. */
    public function onTermField(mixed $id, mixed $termId = null, mixed $field = null): void
    {
        if ($field === '_pll_strings_translations') {
            $this->autoPurger->mark(Event::StringsTranslated);
        }
    }

    /** Una voce appena scelta ma non ancora salvata in un menu arriva con il menu 0. */
    public function onMenuItem(mixed $menuId): void
    {
        if (is_numeric($menuId) && (int) $menuId > 0) {
            $this->autoPurger->mark(Event::MenuChanged);
        }
    }

    public function onPluginToggle(mixed $plugin): void
    {
        // Spegnendo questo plugin resterebbe nel cron un tentativo che nessuno esegue.
        if ($plugin !== plugin_basename(dirname(__DIR__) . '/pls-nginx-cache-manager.php')) {
            $this->autoPurger->mark(Event::PluginToggled);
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
