import { initInstall } from './modules/install';
import { drawQr } from './modules/qr';
import { postJson } from './modules/http';

// ---------------------------------------------------------------
// Tarjeta web (PWA): QR dinámico que rota cada 30 s.
// ---------------------------------------------------------------
function initCard(root) {
    const tokenUrl = root.dataset.tokenUrl;
    const canvas = root.querySelector('[data-card-qr]');
    const timer = root.querySelector('[data-card-timer]');
    const offline = root.querySelector('[data-card-offline]');
    const toast = root.querySelector('[data-card-toast]');
    let version = Number(root.dataset.version);
    let timeout;
    let tick;

    const showToast = (text) => {
        toast.textContent = text;
        toast.classList.remove('hidden');
        setTimeout(() => toast.classList.add('hidden'), 3500);
    };

    async function refresh() {
        clearTimeout(timeout);
        clearInterval(tick);
        try {
            const res = await fetch(tokenUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!res.ok) throw new Error(String(res.status));
            const d = await res.json();
            await drawQr(canvas, d.token, Math.min(canvas.parentElement.clientWidth || 240, 320) * Math.min(window.devicePixelRatio || 1, 2));
            offline.classList.add('hidden');

            // ¿Ha cambiado la tarjeta (sello, canje, promo)? -> refrescar vista.
            if (d.version !== version) {
                version = d.version;
                navigator.vibrate?.(100);
                showToast(d.complete ? '🎉 ¡Tarjeta completa! Pide tu premio' : `✂️ ¡Sello añadido! ${d.stamps}/${d.required}`);
                setTimeout(() => window.location.reload(), 1800);
            }

            const total = d.refresh_in;
            let left = total;
            timer.style.width = '100%';
            tick = setInterval(() => {
                left -= 1;
                timer.style.width = `${Math.max(0, (left / 30) * 100)}%`;
            }, 1000);
            timeout = setTimeout(refresh, total * 1000 + 300);
        } catch {
            offline.classList.remove('hidden');
            timeout = setTimeout(refresh, 5000);
        }
    }

    if (tokenUrl && canvas) {
        refresh();
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') refresh();
        });
        // Mientras el cliente sostiene el QR, comprobamos más a menudo si ya le sellaron.
        setInterval(() => document.visibilityState === 'visible' && refresh(), 10000);
    }

    root.querySelector('[data-card-share]')?.addEventListener('click', async () => {
        const url = root.dataset.referralUrl;
        const text = `Únete a la tarjeta de ${root.dataset.shopName} y empieza con un sello de regalo:`;
        if (navigator.share) {
            try { await navigator.share({ title: root.dataset.shopName, text, url }); } catch { /* cancelado */ }
        } else {
            await navigator.clipboard?.writeText(url);
            showToast('Enlace copiado 📋');
        }
    });

    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('/sw.js', { scope: '/c/' }).catch(() => {});
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const card = document.getElementById('card-app');
    if (card) initCard(card);
});

// Alta de cliente: aviso inmediato si el teléfono no son 9 números (el servidor lo vuelve a comprobar).
document.querySelectorAll('form[data-onboarding] input[name="phone"]').forEach((input) => {
    const check = () => {
        const v = input.value.trim();
        let msg = '';
        if (v && /^(\+|00|34\d{9}$)/.test(v)) msg = 'Escribe solo los 9 números, sin +34.';
        else if (v && !/^[6789]\d{8}$/.test(v)) msg = 'Deben ser 9 números seguidos, sin espacios (ej.: 600123456).';
        input.setCustomValidity(msg);
        input.classList.toggle('border-red-500', Boolean(msg));
    };
    input.addEventListener('input', check);
    input.addEventListener('blur', () => { check(); if (input.validationMessage) input.reportValidity(); });
});

initInstall();
