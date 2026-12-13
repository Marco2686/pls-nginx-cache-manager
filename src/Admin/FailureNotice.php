<?php

declare(strict_types=1);

namespace PLS\NginxCacheManager\Admin;

use PLS\NginxCacheManager\AutoPurger;

/** L'avviso quando il sito è cambiato e la cache non si riesce a svuotare. */
final class FailureNotice
{
    public function __construct(private readonly AutoPurger $autoPurger)
    {
    }

    public function render(): void
    {
        if (!current_user_can(PurgeButton::CAPABILITY) || !$this->autoPurger->isStuck()) {
            return;
        }
        printf(
            '<div class="notice notice-error"><p>%s</p></div>',
            esc_html__('Il sito è cambiato ma la cache non si è svuotata: i visitatori possono vedere pagine vecchie. Premi «Svuota cache» nella barra in alto; se non funziona, avvisa chi amministra il server.', 'pls-nginx-cache-manager')
        );
    }
}
