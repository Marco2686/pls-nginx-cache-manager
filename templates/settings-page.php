<?php
/**
 * Pagina Impostazioni → Cache nginx.
 *
 * @var array{
 *     check: \PLS\NginxCacheManager\Result,
 *     chosen: string,
 *     must_choose: bool,
 *     automatic: bool,
 *     groups: array<string, list<\PLS\NginxCacheManager\Event>>,
 *     selected: array<int, \PLS\NginxCacheManager\Event>,
 *     pending: ?\PLS\NginxCacheManager\Pending,
 *     next_retry: int|false,
 *     log: list<array{at: int, reason: string, status: string}>,
 *     saved: ?bool
 * } $view
 */

declare(strict_types=1);

use PLS\NginxCacheManager\Admin\SettingsPage;
use PLS\NginxCacheManager\Messages;
use PLS\NginxCacheManager\Status;

if (!defined('ABSPATH')) {
    exit;
}

$connected = $view['check']->status === Status::Ok;
?>
<div class="wrap">
    <h1><?php esc_html_e('Cache nginx', 'pls-nginx-cache-manager'); ?></h1>

    <?php if ($view['saved'] === true) : ?>
        <div class="notice notice-success"><p><?php esc_html_e('Salvato.', 'pls-nginx-cache-manager'); ?></p></div>
    <?php elseif ($view['saved'] === false) : ?>
        <div class="notice notice-error"><p><?php esc_html_e('Dominio non salvato: non è fra quelli abilitati, o il servizio non risponde. Le altre scelte sono salvate.', 'pls-nginx-cache-manager'); ?></p></div>
    <?php endif; ?>

    <h2><?php esc_html_e('Collegamento', 'pls-nginx-cache-manager'); ?></h2>
    <div class="notice inline <?php echo $connected ? 'notice-success' : 'notice-error'; ?>">
        <p><?php echo esc_html(Messages::forResult($view['check'])); ?></p>
    </div>

    <?php if ($connected && !$view['must_choose']) : ?>
        <p>
            <?php esc_html_e('Dominio abilitato:', 'pls-nginx-cache-manager'); ?>
            <strong><?php echo esc_html(implode(', ', $view['check']->domains)); ?></strong>
        </p>
    <?php endif; ?>
    <p>
        <button type="button" class="button button-primary" data-pls-ncm-purge aria-describedby="pls-ncm-page-status"><?php esc_html_e('Svuota cache', 'pls-nginx-cache-manager'); ?></button>
        <span id="pls-ncm-page-status" class="pls-ncm-page-status" role="status"></span>
    </p>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php wp_nonce_field(SettingsPage::ACTION); ?>
        <input type="hidden" name="action" value="<?php echo esc_attr(SettingsPage::ACTION); ?>">

        <?php if ($view['must_choose']) : ?>
            <p>
                <label for="pls-ncm-domain"><?php esc_html_e('Dominio di questo sito', 'pls-nginx-cache-manager'); ?></label>
                <select id="pls-ncm-domain" name="domain" required>
                    <option value=""><?php esc_html_e('Scegli…', 'pls-nginx-cache-manager'); ?></option>
                    <?php foreach ($view['check']->domains as $domain) : ?>
                        <option value="<?php echo esc_attr($domain); ?>"<?php selected($domain, $view['chosen']); ?>><?php echo esc_html($domain); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
        <?php endif; ?>

        <h2><?php esc_html_e('Svuotamento automatico', 'pls-nginx-cache-manager'); ?></h2>
        <p>
            <label>
                <input type="checkbox" name="automatic" value="1"<?php checked($view['automatic']); ?>>
                <strong><?php esc_html_e('Svuota la cache da solo quando il sito cambia', 'pls-nginx-cache-manager'); ?></strong>
            </label>
        </p>
        <p class="description"><?php esc_html_e('Spento, le scelte qui sotto restano salvate ma non fanno niente. Più modifiche fatte insieme danno un solo svuotamento. Bozze e salvataggi automatici non contano.', 'pls-nginx-cache-manager'); ?></p>

        <div class="pls-ncm-groups">
            <?php foreach ($view['groups'] as $title => $events) : ?>
                <fieldset>
                    <legend><?php echo esc_html($title); ?></legend>
                    <?php foreach ($events as $event) : ?>
                        <label>
                            <input type="checkbox" name="events[]" value="<?php echo esc_attr($event->value); ?>"<?php checked(in_array($event, $view['selected'], true)); ?>>
                            <span>
                                <?php echo esc_html(Messages::event($event)); ?>
                                <?php foreach ($event->hooks() as $hook) : ?>
                                    <code><?php echo esc_html($hook); ?></code>
                                <?php endforeach; ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
            <?php endforeach; ?>
        </div>
        <?php submit_button(__('Salva', 'pls-nginx-cache-manager')); ?>
    </form>

    <div id="pls-ncm-log">
    <h2><?php esc_html_e('Ultimi svuotamenti', 'pls-nginx-cache-manager'); ?></h2>
    <?php if ($view['pending'] !== null) : ?>
        <div class="notice notice-warning inline"><p>
            <?php
            printf(
                /* translators: 1: giorno e ora, 2: motivo */
                esc_html__('In attesa dal %1$s: %2$s.', 'pls-nginx-cache-manager'),
                esc_html((string) wp_date('d/m/Y H:i:s', (int) $view['pending']->firstRequestedAt)),
                esc_html(Messages::reason($view['pending']->reason))
            );
            if ($view['next_retry'] !== false) {
                echo ' ';
                printf(
                    /* translators: %s: ora */
                    esc_html__('Nuovo tentativo dalle %s, quando gira il cron.', 'pls-nginx-cache-manager'),
                    esc_html((string) wp_date('H:i', $view['next_retry']))
                );
            }
            ?>
        </p></div>
    <?php endif; ?>
    <?php if ($view['log'] === []) : ?>
        <p><?php esc_html_e('Nessuno svuotamento ancora.', 'pls-nginx-cache-manager'); ?></p>
    <?php else : ?>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th scope="col"><?php esc_html_e('Quando', 'pls-nginx-cache-manager'); ?></th>
                    <th scope="col"><?php esc_html_e('Perché', 'pls-nginx-cache-manager'); ?></th>
                    <th scope="col"><?php esc_html_e('Esito', 'pls-nginx-cache-manager'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($view['log'] as $entry) : ?>
                    <tr>
                        <td><?php echo esc_html((string) wp_date('d/m/Y H:i:s', $entry['at'])); ?></td>
                        <td><?php echo esc_html(Messages::reason($entry['reason'])); ?></td>
                        <td><?php echo esc_html(Messages::outcome($entry['status'])); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    </div>
</div>
