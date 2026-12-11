import { renderAllQr } from './modules/qr';
import { initInstall } from './modules/install';

// App del barbero (PWA): botón de instalar y service worker solo del panel /admin/.
initInstall();
if ('serviceWorker' in navigator && location.pathname.startsWith('/admin')) {
    navigator.serviceWorker.register('/admin/sw.js', { scope: '/admin/' }).catch(() => {});
}

document.addEventListener('DOMContentLoaded', async () => {
    renderAllQr();

    // Botones "Copiar" (enlaces de acceso).
    document.querySelectorAll('[data-copy]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const input = btn.parentElement.querySelector('[data-copy-source]');
            input.select();
            try {
                await navigator.clipboard.writeText(input.value);
            } catch {
                document.execCommand('copy');
            }
            const text = btn.textContent;
            btn.textContent = '¡Copiado!';
            setTimeout(() => (btn.textContent = text), 1500);
        });
    });

    // Confirmaciones sin handlers inline (CSP).
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            if (!confirm(form.dataset.confirm)) e.preventDefault();
        });
    });

    // Evita dobles envíos en formularios de acciones.
    document.querySelectorAll('form').forEach((form) => {
        form.addEventListener('submit', (e) => {
            if (e.defaultPrevented) return;
            form.querySelectorAll('button[type=submit],button:not([type])').forEach((b) => setTimeout(() => (b.disabled = true), 0));
        });
    });

    const scanner = document.getElementById('scanner-app');
    if (scanner) {
        const { initScanner } = await import('./modules/scanner');
        initScanner(scanner);
    }
});
