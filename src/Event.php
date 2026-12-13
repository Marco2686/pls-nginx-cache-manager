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
    case MediaChanged      = 'media_changed';
    case StringsTranslated = 'strings_translated';
    case CustomFields      = 'custom_fields';
    case MenuChanged       = 'menu_changed';
    case WidgetsChanged    = 'widgets_changed';
    case ThemeSettings     = 'theme_settings';
    case YoothemeTemplates = 'yootheme_templates';
    case ThemeSwitched     = 'theme_switched';
    case CoreUpdated       = 'core_updated';
    case PluginsUpdated    = 'plugins_updated';
    case PluginToggled     = 'plugin_toggled';
    case ThemesUpdated     = 'themes_updated';
    case Nightly           = 'nightly';

    public function enabledByDefault(): bool
    {
        return !in_array($this, [self::Nightly, self::CustomFields], true);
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
            self::MediaChanged      => ['attachment_updated', 'delete_attachment'],
            self::StringsTranslated => ['added_term_meta, updated_term_meta: _pll_strings_translations'],
            self::CustomFields      => ['added_post_meta', 'updated_post_meta', 'deleted_post_meta'],
            self::MenuChanged       => ['wp_update_nav_menu', 'wp_update_nav_menu_item', 'wp_delete_nav_menu'],
            self::WidgetsChanged    => ['added_option, updated_option: widget_*, sidebars_widgets'],
            self::ThemeSettings     => ['customize_save_after', 'added_option, updated_option: theme_mods_*'],
            self::YoothemeTemplates => ['added_option, updated_option: yootheme'],
            self::ThemeSwitched     => ['switch_theme'],
            self::CoreUpdated       => ['upgrader_process_complete: core, translation'],
            self::PluginsUpdated    => ['upgrader_process_complete: plugin'],
            self::PluginToggled     => ['activated_plugin', 'deactivated_plugin'],
            self::ThemesUpdated     => ['upgrader_process_complete: theme'],
            self::Nightly           => [Schedule::NIGHT_HOOK],
        };
    }
}
