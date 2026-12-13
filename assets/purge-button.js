(() => {
    'use strict';

    const settings = window.plsNcm;
    const barItem = document.getElementById('wp-admin-bar-pls-ncm-purge');
    const barButton = barItem?.querySelector('a');
    // Un pulsante nella barra in alto, uno nella pagina delle impostazioni: ognuno ha il suo esito.
    const controls = [
        { button: barButton, status: barItem?.querySelector('.pls-ncm-status') },
        {
            button: document.querySelector('[data-pls-ncm-purge]'),
            status: document.getElementById('pls-ncm-page-status'),
        },
    ].filter(({ button, status }) => button && status);
    if (!settings || controls.length === 0) {
        return;
    }

    // Più dell'attesa massima del plugin (verifica e svuotamento insieme).
    const TIMEOUT = 20000;
    let busy = false;

    const request = async () => {
        const response = await fetch(settings.url, {
            method: 'POST',
            credentials: 'same-origin',
            body: new URLSearchParams({ action: settings.action, nonce: settings.nonce }),
            signal: AbortSignal.timeout(TIMEOUT),
        });
        const text = await response.text();
        // WordPress risponde «0» a chi non ha più la sessione.
        if (text === '0') {
            return { success: false, message: settings.expired };
        }
        const reply = JSON.parse(text);
        return { success: reply.success === true, message: reply.data.message };
    };

    // Nella pagina delle impostazioni l'elenco degli svuotamenti si aggiorna senza ricaricare.
    const refreshLog = async () => {
        const log = document.getElementById('pls-ncm-log');
        if (!log) {
            return;
        }
        try {
            const response = await fetch(window.location.href, { credentials: 'same-origin' });
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const fresh = page.getElementById('pls-ncm-log');
            if (fresh) {
                log.replaceWith(fresh);
            }
        } catch {
            // L'esito è già mostrato: l'elenco si aggiornerà alla prossima apertura.
        }
    };

    const setDisabled = (disabled) => {
        controls.forEach(({ button }) => button.setAttribute('aria-disabled', String(disabled)));
    };

    const purge = async (status) => {
        if (busy) {
            return;
        }
        busy = true;
        setDisabled(true);
        controls.forEach((control) => { control.status.textContent = ''; });
        status.classList.remove('is-error');
        status.textContent = settings.working;

        let result;
        try {
            result = await request();
        } catch {
            result = { success: false, message: settings.failed };
        }

        status.textContent = result.message;
        status.classList.toggle('is-error', !result.success);
        setDisabled(false);
        busy = false;
        refreshLog();
    };

    document.addEventListener('click', (event) => {
        const pressed = controls.find(({ button }) => button.contains(event.target));
        if (pressed) {
            event.preventDefault();
            purge(pressed.status);
        } else if (!busy && !controls.some(({ status }) => status.contains(event.target))) {
            controls.forEach(({ status }) => { status.textContent = ''; });
        }
    });

    // Nella barra il pulsante è un link: con ruolo di pulsante deve valere anche la barra spaziatrice.
    barButton?.setAttribute('role', 'button');
    barButton?.addEventListener('keydown', (event) => {
        if (event.key === ' ') {
            event.preventDefault();
            barButton.click();
        }
    });
})();
