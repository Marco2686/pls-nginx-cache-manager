<?php
/**
 * Pagina Impostazioni → Cache nginx.
 *
 * @var array{
 *     check: \PLS\NginxCacheManager\Result,
 *     chosen: string,
 *     must_choose: bool,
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
        <div class="notice notice-error"><p><?php esc_html_e('Non salvato: il dominio non è fra quelli abilitati, o il servizio non risponde.', 'pls-nginx-cache-manager'); ?></p></div>
    <?php endif; ?>

    <h2><?php esc_html_e('Collegamento', 'pls-nginx-cache-manager'); ?></h2>
    <div class="notice inline <?php echo $connected ? 'notice-success' : 'notice-error'; ?>">
        <p><?php echo esc_html(Messages::forResult($view['check'])); ?></p>
    </div>

    <?php if ($view['must_choose']) : ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field(SettingsPage::ACTION); ?>
            <input type="hidden" name="action" value="<?php echo esc_attr(SettingsPage::ACTION); ?>">
            <p>
                <label for="pls-ncm-domain"><?php esc_html_e('Dominio di questo sito', 'pls-nginx-cache-manager'); ?></label>
                <select id="pls-ncm-domain" name="domain" required>
                    <option value=""><?php esc_html_e('Scegli…', 'pls-nginx-cache-manager'); ?></option>
                    <?php foreach ($view['check']->domains as $domain) : ?>
                        <option value="<?php echo esc_attr($domain); ?>"<?php selected($domain, $view['chosen']); ?>><?php echo esc_html($domain); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
            <?php submit_button(__('Salva', 'pls-nginx-cache-manager')); ?>
        </form>
    <?php elseif ($connected) : ?>
        <p>
            <?php esc_html_e('Dominio abilitato:', 'pls-nginx-cache-manager'); ?>
            <strong><?php echo esc_html(implode(', ', $view['check']->domains)); ?></strong>
        </p>
    <?php endif; ?>

    <h2><?php esc_html_e('Ultimi svuotamenti', 'pls-nginx-cache-manager'); ?></h2>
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
