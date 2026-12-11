// Vista previa en vivo del diseño de la tarjeta (componente Alpine).
export function brandingPreview(initial) {
    return {
        ...initial,
        get safeStamps() {
            const n = parseInt(this.stamps, 10);
            return Number.isFinite(n) ? Math.min(12, Math.max(4, n)) : 10;
        },
        get previewStamps() {
            return Math.min(this.preview, this.safeStamps);
        },
        get cols() {
            return this.safeStamps <= 6 ? this.safeStamps : Math.ceil(this.safeStamps / 2);
        },
        get lowContrast() {
            const lum = (hex) => {
                const m = /^#?([0-9a-f]{6})$/i.exec(hex || '');
                if (!m) return 0;
                const [r, g, b] = [0, 2, 4].map((i) => parseInt(m[1].slice(i, i + 2), 16) / 255)
                    .map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
                return 0.2126 * r + 0.7152 * g + 0.0722 * b;
            };
            const [a, b] = [lum(this.bg), lum(this.fg)].sort((x, y) => y - x);
            return (a + 0.05) / (b + 0.05) < 3;
        },
        previewLogo(event) {
            const file = event.target.files?.[0];
            if (file) this.logo = URL.createObjectURL(file);
        },
    };
}
