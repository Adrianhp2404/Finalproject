// fetch JSON con CSRF (Laravel) y manejo de errores uniforme.
export async function postJson(url, data = {}) {
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    const res = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': token,
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(data),
    });
    let body = {};
    try {
        body = await res.json();
    } catch {
        body = {};
    }
    if (res.status === 429) {
        body = { status: 'error', code: 'rate_limited', message: 'Demasiados intentos. Espera unos segundos.' };
    } else if (res.status === 419) {
        body = { status: 'error', code: 'csrf', message: 'La sesión ha caducado. Recarga la página.' };
    } else if (!body.status && !res.ok) {
        body = { status: 'error', code: 'http_' + res.status, message: body.message || 'Error inesperado.' };
    }
    return { ok: res.ok, status: res.status, body };
}
