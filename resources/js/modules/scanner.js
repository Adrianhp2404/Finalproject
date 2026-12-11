import { postJson } from './http';

/**
 * Modo escáner del barbero.
 * 1) BarcodeDetector nativo (Chrome Android, rapidísimo).
 * 2) Fallback html5-qrcode (iOS Safari y resto), cargado bajo demanda.
 */
export function initScanner(root) {
    const scanUrl = root.dataset.scanUrl;
    const video = root.querySelector('[data-scanner-video]');
    const idle = root.querySelector('[data-scanner-idle]');
    const startBtn = root.querySelector('[data-scanner-start]');
    const panel = root.querySelector('[data-scanner-result]');
    const title = panel.querySelector('[data-result-title]');
    const icon = panel.querySelector('[data-result-icon]');
    const bodyEl = panel.querySelector('[data-result-body]');
    const actions = panel.querySelector('[data-result-actions]');

    let busy = false;
    let lastToken = '';
    let lastAt = 0;
    let stopCamera = () => {};

    const tones = {
        ok: 'bg-emerald-50 ring-emerald-200 text-emerald-900',
        warn: 'bg-amber-50 ring-amber-200 text-amber-900',
        error: 'bg-red-50 ring-red-200 text-red-900',
    };

    // Iconos fijos (sin datos externos): check, aviso y cruz.
    const icons = {
        ok: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
        warn: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M12 6v7M12 17.5v.5"/></svg>',
        error: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6l12 12M18 6L6 18"/></svg>',
    };
    const badgeTones = { ok: 'bg-emerald-600', warn: 'bg-amber-600', error: 'bg-red-600' };

    function show(tone, heading, text, buttons = []) {
        panel.className = `rounded-2xl p-4 shadow ring-1 ${tones[tone]}`;
        icon.innerHTML = icons[tone];
        icon.className = `bp-badge ${badgeTones[tone]}`;
        void panel.offsetWidth; // reinicia la animación aunque ya estuviera visible
        panel.classList.add('bp-pop');
        title.textContent = heading;
        bodyEl.textContent = text;
        actions.replaceChildren(
            ...buttons.map(({ label, cls, onClick, href }) => {
                const el = document.createElement(href ? 'a' : 'button');
                el.className = `rounded-lg px-4 py-2 text-sm font-semibold ${cls || 'bg-gray-900 text-white'}`;
                el.textContent = label;
                if (href) el.href = href;
                else {
                    el.type = 'button';
                    el.addEventListener('click', onClick);
                }
                return el;
            }),
        );
        panel.classList.remove('hidden');
    }

    const progress = (d) => `${d.customer} · ${d.stamps}/${d.required} sellos`;

    async function submit(token, method, extra = {}) {
        busy = true;
        const { body } = await postJson(scanUrl, { token, method, ...extra });
        handle(body, token, method);
    }

    function handle(d, token, method) {
        const resume = (ms) => setTimeout(() => (busy = false), ms);
        const redeemBtn = d.complete && d.customer_url ? [{ label: '🎁 Ir a canjear', href: d.customer_url, cls: 'bg-amber-600 text-white' }] : [];

        switch (d.status) {
            case 'stamped':
                navigator.vibrate?.(80);
                show(
                    d.completed ? 'warn' : 'ok',
                    d.replayed ? 'Ya estaba sellado ✔' : d.completed ? '🎉 ¡Tarjeta completa!' : '✅ Sello añadido',
                    d.completed ? `${progress(d)} · Premio: ${d.reward}` : progress(d),
                    redeemBtn,
                );
                resume(2500);
                break;
            case 'needs_confirmation':
                navigator.vibrate?.([40, 40, 40]);
                show('warn', `¿Sellar a ${d.customer}?`, `${d.stamps}/${d.required} sellos. ${d.message}`, [
                    {
                        label: '✔ Confirmar sello',
                        cls: 'bg-emerald-600 text-white',
                        onClick: () => submit(token, method, { confirm: true, idempotency_key: crypto.randomUUID() }),
                    },
                    { label: 'Cancelar', cls: 'bg-white text-gray-800 ring-1 ring-gray-300', onClick: () => { panel.classList.add('hidden'); busy = false; } },
                ]);
                break;
            default: {
                navigator.vibrate?.(200);
                let text = d.message || 'Error';
                if (d.code === 'cooldown' && d.retry_at) {
                    text += ` Próximo sello posible: ${new Date(d.retry_at).toLocaleString('es-ES', { weekday: 'short', hour: '2-digit', minute: '2-digit' })}.`;
                }
                show('error', d.customer ? `${d.customer}` : 'No se pudo sellar', text, d.code === 'card_full' ? redeemBtn : []);
                resume(3000);
            }
        }
    }

    function onDetected(token) {
        const now = Date.now();
        if (busy || (token === lastToken && now - lastAt < 5000)) return;
        lastToken = token;
        lastAt = now;
        submit(token, 'scanner');
    }

    async function startNative() {
        const detector = new window.BarcodeDetector({ formats: ['qr_code'] });
        const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 1280 } }, audio: false });
        video.srcObject = stream;
        await video.play();
        let running = true;
        const loop = async () => {
            if (!running) return;
            if (!busy && video.readyState >= 2) {
                try {
                    const codes = await detector.detect(video);
                    if (codes[0]?.rawValue) onDetected(codes[0].rawValue);
                } catch { /* frame no disponible */ }
            }
            setTimeout(loop, 120);
        };
        loop();
        return () => { running = false; stream.getTracks().forEach((t) => t.stop()); };
    }

    async function startFallback() {
        const { Html5Qrcode, Html5QrcodeSupportedFormats } = await import('html5-qrcode');
        video.classList.add('hidden');
        const holder = root.querySelector('#scanner-fallback');
        holder.classList.remove('hidden');
        const scanner = new Html5Qrcode('scanner-fallback', { formatsToSupport: [Html5QrcodeSupportedFormats.QR_CODE], verbose: false });
        await scanner.start({ facingMode: 'environment' }, { fps: 15, qrbox: (w, h) => ({ width: Math.min(w, h) * 0.8, height: Math.min(w, h) * 0.8 }) }, onDetected, () => {});
        return () => scanner.stop().catch(() => {});
    }

    startBtn.addEventListener('click', async () => {
        startBtn.disabled = true;
        try {
            let native = false;
            if ('BarcodeDetector' in window) {
                const formats = await window.BarcodeDetector.getSupportedFormats?.();
                native = !formats || formats.includes('qr_code');
            }
            stopCamera = native ? await startNative() : await startFallback();
            idle.classList.add('hidden');
        } catch (e) {
            startBtn.disabled = false;
            show('error', 'No se pudo abrir la cámara', 'Revisa los permisos de cámara del navegador (se necesita HTTPS).');
        }
    });

    window.addEventListener('pagehide', () => stopCamera());
}
