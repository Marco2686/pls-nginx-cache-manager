# PLS Nginx Cache Manager

Svuota la cache nginx di Plesk da WordPress, con un pulsante nella barra in alto. Serve il servizio
`pls-nginx-cache-manager-server` installato sullo stesso server: il plugin da solo non può svuotare niente.

- **Pulsante «Svuota cache»**: amministratori ed editor (chi ha `edit_others_posts`).
- **Svuotamento automatico** quando il sito cambia. L'amministratore sceglie quali eventi contano.
- **Impostazioni → Cache nginx**: solo amministratori. Collegamento, pulsante, scelta degli eventi, ultimi 20 svuotamenti.
- Se il servizio non c'è o non risponde, il sito funziona come sempre.

Servono PHP 8.4 e WordPress 7.2.

## Installazione

1. Chi amministra il server installa il servizio e abilita il sito (`docs/installazione.md` nella sua repo).
2. Si carica lo zip da Plugin → Aggiungi → Carica plugin e lo si attiva.
3. In Impostazioni → Cache nginx il collegamento deve risultare funzionante. Se il sito ha più domini abilitati, si
   sceglie il suo.

Un socket in un percorso diverso si indica solo in `wp-config.php`:

```php
define('PLS_NCM_SOCKET', '/percorso/del/socket.sock');
```

## Svuotamento automatico

Acceso in partenza, con tutti gli eventi tranne la notte e i campi personalizzati. Ogni casella si accende e si spegne da sola:

| Evento | Segnale di WordPress |
|---|---|
| Contenuto pubblicato, modificato, tolto dal sito | `transition_post_status`, `before_delete_post` |
| Categorie, tag e altre tassonomie visibili | `created_term`, `edited_term`, `delete_term` |
| File della libreria media modificato o eliminato | `attachment_updated`, `delete_attachment` |
| Traduzioni delle stringhe di Polylang | `added_term_meta`, `updated_term_meta` sul campo `_pll_strings_translations` |
| Campi personalizzati di un contenuto pubblicato | `added_post_meta`, `updated_post_meta`, `deleted_post_meta` |
| Menu | `wp_update_nav_menu`, `wp_update_nav_menu_item`, `wp_delete_nav_menu` |
| Widget | `added_option`, `updated_option` su `widget_*` e `sidebars_widgets` |
| Impostazioni del tema | `customize_save_after`, opzioni `theme_mods_*` |
| Modelli di YOOtheme | opzione `yootheme` |
| Cambio di tema | `switch_theme` |
| Aggiornamenti di WordPress, plugin, temi | `upgrader_process_complete` |
| Plugin attivato o disattivato | `activated_plugin`, `deactivated_plugin` |
| Ogni notte alle 00:05 | cron: serve ai contenuti che cambiano con la data |

- Bozze, revisioni e contenuti interni non contano.
- Cento modifiche nella stessa richiesta danno uno svuotamento solo, dopo aver risposto a chi salva.
- Se è troppo presto si aspetta in sottofondo e si riprova; se il servizio non risponde ci pensa il cron, fino a 5 volte.
  Poi, o dopo 30 minuti, amministratori ed editor vedono un avviso finché uno svuotamento riesce.

Il tema e gli altri plugin non devono sapere che questo plugin esiste: è lui che ascolta WordPress.

### Campi personalizzati

Serve quando qualcosa cambia una pagina pubblicata scrivendo solo un campo, senza salvare il contenuto: per esempio un PDF
convertito in sottofondo. È spento in partenza perché altri plugin scrivono campi di continuo. Conta solo se a scrivere è chi
può modificare quel contenuto, mai aprendo una pagina. Non conta da WP-CLI o dal cron. Se dopo averlo acceso l'elenco
degli ultimi svuotamenti si riempie di «Campi personalizzati», è meglio spegnerlo.

### Limiti

- Una pagina chiesta mentre si salva può tornare in cache con il contenuto di prima, per la durata della cache.
- Se PHP viene fermato a metà di un salvataggio, quella modifica può non svuotare la cache.
- I file modificati senza passare da WordPress, via FTP o con un rilascio, non si vedono: serve il pulsante.
- Non è pensato per le reti di siti (multisito).

## Com'è fatto

| File | Cosa fa |
|---|---|
| `src/Plugin.php` | Compone le classi e registra gli hook, tranne quelli delle modifiche del sito |
| `src/SocketClient.php` | Una riga di richiesta, una di risposta, sempre entro un tempo massimo |
| `src/Purger.php` | Sceglie il dominio, chiede lo svuotamento, registra l'esito |
| `src/Event.php` | Gli eventi fra cui scegliere, con i loro hook |
| `src/ChangeWatcher.php` | Ascolta gli hook di WordPress e li traduce in eventi |
| `src/AutoPurger.php` | Un segno durante la richiesta, uno svuotamento alla fine, nuovi tentativi con il cron |
| `src/Schedule.php` | Gli eventi del plugin nel cron di WordPress |
| `src/Store.php`, `src/Pending.php` | Le opzioni nel database: `pls_ncm_settings`, `pls_ncm_log`, `pls_ncm_pending`, `pls_ncm_purged_at` |
| `src/Status.php`, `src/Result.php`, `src/Messages.php` | Esiti e testi |
| `src/Admin/` | Pulsante con la sua azione AJAX, pagina delle impostazioni, avviso |

I messaggi fra plugin e servizio sono descritti in `docs/protocol.md` nella repo del servizio. Gli esempi in
`tests/protocol-examples.json` devono restare uguali nelle due repo.

## Sviluppo

`composer install` mette gli strumenti, poi `composer test`, `composer analyse`, `composer format`. Lo zip si crea con
`sh build/build.sh` e finisce in `dist/`.
