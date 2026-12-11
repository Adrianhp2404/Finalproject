// «Instalar app» (PWA): Android/Chrome usa el aviso nativo; iPhone muestra los pasos.
// Se usa tanto en la tarjeta del cliente como en el panel del barbero.
export function initInstall() {
    const box = document.querySelector('[data-install-app]');
    if (!box) return;
    const standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    if (standalone) return; // ya instalada

    const button = box.querySelector('[data-install-button]');
    const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const android = /android/i.test(navigator.userAgent);
    let deferred = null;

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferred = e;
        box.classList.remove('hidden');
    });
    window.addEventListener('appinstalled', () => box.classList.add('hidden'));

    // En iPhone no hay aviso nativo: se enseñan los pasos. En Android, si el navegador no lanza
    // el aviso (p. ej. otro navegador), se explica cómo hacerlo desde su menú.
    if (ios || android) box.classList.remove('hidden');

    button.addEventListener('click', async () => {
        if (deferred) {
            deferred.prompt();
            await deferred.userChoice;
            deferred = null;
            return;
        }
        box.querySelector(ios ? '[data-install-ios]' : '[data-install-other]').classList.toggle('hidden');
    });
}
