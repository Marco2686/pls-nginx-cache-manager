# PLS Nginx Cache Manager

Svuota la cache nginx di Plesk da WordPress, con un pulsante nella barra in alto. Serve il servizio
`pls-nginx-cache-manager-server` installato sullo stesso server: il plugin da solo non può svuotare niente.

- **Pulsante «Svuota cache»**: amministratori ed editor (chi ha `edit_others_posts`).
- **Impostazioni → Cache nginx**: solo amministratori. Stato del collegamento, dominio, ultimi 20 svuotamenti.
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

## Com'è fatto

| File | Cosa fa |
|---|---|
| `src/Plugin.php` | Compone le classi e registra tutti gli hook |
| `src/SocketClient.php` | Una riga di richiesta, una di risposta, sempre entro un tempo massimo |
| `src/Purger.php` | Sceglie il dominio, chiede lo svuotamento, registra l'esito |
| `src/Store.php` | Le due opzioni nel database: `pls_ncm_settings`, `pls_ncm_log` |
| `src/Status.php`, `src/Result.php`, `src/Messages.php` | Esiti e testi |
| `src/Admin/` | Pulsante con la sua azione AJAX, pagina delle impostazioni |

I messaggi fra plugin e servizio sono descritti in `docs/protocol.md` nella repo del servizio. Gli esempi in
`tests/protocol-examples.json` devono restare uguali nelle due repo.

## Sviluppo

`composer install` mette gli strumenti, poi `composer test`, `composer analyse`, `composer format`. Lo zip si crea con
`sh build/build.sh` e finisce in `dist/`.
