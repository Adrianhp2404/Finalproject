// Portada: la tarjeta de muestra se sella de verdad (en el navegador, sin guardar nada).
const demo = document.querySelector('[data-demo]');

if (demo) {
    const slots = [...demo.querySelectorAll('.bp-slot')];
    const count = demo.querySelector('[data-card-count]');
    const button = demo.querySelector('[data-demo-stamp]');
    const label = demo.querySelector('[data-demo-label]');
    const status = demo.querySelector('[data-demo-status]');
    const total = slots.length;
    let stamps = 0;

    const render = () => {
        count.textContent = `${stamps}/${total}`;
        if (stamps === total) {
            status.textContent = '¡Tarjeta completa! Toca para canjear el premio.';
            label.textContent = 'Canjear';
        } else if (stamps > 0) {
            const left = total - stamps;
            status.textContent = left === 1 ? 'Le queda 1 sello para el premio.' : `Le quedan ${left} sellos para el premio.`;
            label.textContent = 'Sellar';
        }
    };

    button.addEventListener('click', () => {
        if (stamps === total) {
            slots.forEach((s) => s.classList.remove('bp-slot--on', 'bp-slot--new'));
            stamps = 0;
            status.textContent = 'Premio canjeado. La tarjeta vuelve a empezar.';
            label.textContent = 'Sellar';
            count.textContent = `0/${total}`;
            return;
        }
        const slot = slots[stamps];
        slot.classList.remove('bp-slot--new');
        void slot.offsetWidth; // reinicia la animación
        slot.classList.add('bp-slot--on', 'bp-slot--new');
        slot.setAttribute('aria-label', 'Sello conseguido');
        stamps += 1;
        if (navigator.vibrate) navigator.vibrate(18);
        render();
    });
}
