import QRCode from 'qrcode';

/** Dibuja un QR en un <canvas>. */
export async function drawQr(canvas, text, size = 240) {
    const cssWidth = canvas.clientWidth;
    await QRCode.toCanvas(canvas, text, {
        width: Math.round(size),
        margin: 4, // zona de silencio estándar: las cámaras lo leen mejor
        errorCorrectionLevel: 'M',
        color: { dark: '#111111', light: '#ffffff' },
    });
    // La librería fija ancho/alto en píxeles; dejamos que mande el CSS (nítido en pantallas retina).
    canvas.style.width = cssWidth ? `${cssWidth}px` : '100%';
    canvas.style.maxWidth = '100%';
    canvas.style.height = 'auto';
}

/** Descarga el QR en PNG de alta resolución (para imprimir). */
export async function downloadQr(text, filename = 'qr.png') {
    const url = await QRCode.toDataURL(text, { width: 1600, margin: 4, errorCorrectionLevel: 'M', color: { dark: '#000000', light: '#ffffff' } });
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
}

/** Renderiza todos los <canvas data-qr="..."> de la página. */
export function renderAllQr() {
    document.querySelectorAll('canvas[data-qr]').forEach((c) => {
        const size = Math.max(c.clientWidth, 128) * Math.min(window.devicePixelRatio || 1, 2);
        drawQr(c, c.dataset.qr, size);
    });
    document.querySelectorAll('[data-qr-download]').forEach((b) => {
        b.addEventListener('click', () => downloadQr(b.dataset.qrDownload, b.dataset.qrFilename || 'qr.png'));
    });
}
