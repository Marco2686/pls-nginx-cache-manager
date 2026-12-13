(() => {
    'use strict';

    const settings = window.plsNcm;
    const item = document.getElementById('wp-admin-bar-pls-ncm-purge');
    const button = item?.querySelector('a');
    const status = item?.querySelector('.pls-ncm-status');
    if (!settings || !button || !status) {
        return;
    }

    // Più dell'attesa massima del plugin (verifica e svuotamento insieme).
    const TIMEOUT = 20000;
    let busy = false;

    button.setAttribute('role', 'button');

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

    const purge = async () => {
        if (busy) {
            return;
        }
        busy = true;
        button.setAttribute('aria-disabled', 'true');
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
        button.removeAttribute('aria-disabled');
        busy = false;
    };

    document.addEventListener('click', (event) => {
        if (button.contains(event.target)) {
            event.preventDefault();
            purge();
        } else if (!busy && !status.contains(event.target)) {
            status.textContent = '';
        }
    });

    // Un elemento con ruolo di pulsante si attiva anche con la barra spaziatrice.
    button.addEventListener('keydown', (event) => {
        if (event.key === ' ') {
            event.preventDefault();
            purge();
        }
    });
})();
