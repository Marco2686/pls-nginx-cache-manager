# Changelog

## 0.3.0 · 13/12/2026

- Nuovi eventi, accesi in partenza: file della libreria media, traduzioni delle stringhe di Polylang, plugin attivati o
  disattivati. Le voci di menu contano anche quando si salvano una per una.
- Nuovo evento «Campi personalizzati di un contenuto pubblicato», spento in partenza.
- Tolti l'azione `pls_ncm_request_purge` e il filtro `pls_ncm_should_purge`: il tema e gli altri plugin non devono
  conoscere questo plugin.
- Accendendo o spegnendo lo svuotamento notturno non si possono più perdere eventi programmati nello stesso momento da altri.
- Verde dell'esito più scuro, per leggerlo meglio.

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
