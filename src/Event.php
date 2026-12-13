<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager;

/** Le modifiche del sito che possono svuotare la cache: ognuna si accende e si spegne da sola. */
enum Event: string
{
    case ContentPublished  = 'content_published';
    case ContentUpdated    = 'content_updated';
    case ContentRemoved    = 'content_removed';
    case TermsChanged      = 'terms_changed';
    case MenuChanged       = 'menu_changed';
    case WidgetsChanged    = 'widgets_changed';
    case ThemeSettings     = 'theme_settings';
    case YoothemeTemplates = 'yootheme_templates';
    case ThemeSwitched     = 'theme_switched';
    case CoreUpdated       = 'core_updated';
    case PluginsUpdated    = 'plugins_updated';
    case ThemesUpdated     = 'themes_updated';
    case Nightly           = 'nightly';

    public function enabledByDefault(): bool
    {
        return $this !== self::Nightly;
    }

    /**
     * Da dove arriva il segnale: hook di WordPress, seguiti dalle opzioni ascoltate.
     *
     * @return list<string>
     */
    public function hooks(): array
    {
        return match ($this) {
            self::ContentPublished, self::ContentUpdated => ['transition_post_status'],
            self::ContentRemoved    => ['transition_post_status', 'before_delete_post'],
            self::TermsChanged      => ['created_term', 'edited_term', 'delete_term'],
            self::MenuChanged       => ['wp_update_nav_menu', 'wp_delete_nav_menu'],
            self::WidgetsChanged    => ['updated_option: widget_*, sidebars_widgets'],
            self::ThemeSettings     => ['customize_save_after', 'updated_option: theme_mods_*'],
            self::YoothemeTemplates => ['updated_option: yootheme'],
            self::ThemeSwitched     => ['switch_theme'],
            self::CoreUpdated       => ['upgrader_process_complete: core, translation'],
            self::PluginsUpdated    => ['upgrader_process_complete: plugin'],
            self::ThemesUpdated     => ['upgrader_process_complete: theme'],
            self::Nightly           => [AutoPurger::NIGHT_HOOK],
        };
    }
}
