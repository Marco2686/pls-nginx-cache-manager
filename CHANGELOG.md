# Changelog

## 0.2.0 · 13/12/2026

- Svuotamento automatico quando il sito cambia, con la scelta degli eventi e un interruttore generale. Acceso in partenza.
- Svuotamento notturno facoltativo, spento in partenza.
- Nuovi tentativi se il servizio non risponde, e un avviso per amministratori ed editor.
- Pulsante «Svuota cache» anche nella pagina delle impostazioni; l'elenco si aggiorna da solo.
- Azione `pls_ncm_request_purge` e filtro `pls_ncm_should_purge` per altri plugin e per il tema.

## 0.1.0 · 13/12/2026

- Pulsante «Svuota cache» nella barra in alto, con l'esito senza ricaricare la pagina.
- Pagina Impostazioni → Cache nginx: collegamento, dominio, ultimi 20 svuotamenti.
- Collegamento al servizio sul socket Unix, con tempi massimi.
