# 💈 BarberPass

Plataforma SaaS (marca blanca, multi-barbería) de **tarjetas de fidelidad digitales**:
el cliente escanea el QR del local, crea su tarjeta en 10 segundos (o entra a la suya con teléfono y contraseña) y
guarda la tarjeta en **Apple Wallet**, **Google Wallet** o como **PWA**. El barbero
sella escaneando con la cámara de su móvil el QR de la tarjeta del cliente.

- Arquitectura, esquema de datos y decisiones: [`docs/ARQUITECTURA.md`](docs/ARQUITECTURA.md)
- Certificados y cuentas de Apple/Google: [`docs/CERTIFICADOS.md`](docs/CERTIFICADOS.md)

## Cómo funciona el negocio
1. **Tú (la empresa)** entras en `/empresa`, configuras una sola vez las credenciales de Apple y Google Wallet (sirven para todas las barberías) y das de alta cada barbería.
2. Al crear una barbería se genera un **enlace de acceso** para su dueño (válido 7 días, de un solo uso). Se lo envías por email o WhatsApp.
3. El dueño abre el enlace, elige su contraseña y gestiona su negocio desde `/admin`: diseño de la tarjeta, clientes, sellos, promociones y su equipo de barberos (a los que también invita con enlace).
4. Desde `/empresa` ves todas las barberías, sus números, puedes suspenderlas/reactivarlas y regenerar enlaces de acceso.

## Funcionalidades
- **Captación** `/b/{slug}`: nombre + teléfono/email, consentimiento RGPD, honeypot, referidos `?ref=`.
  Si el contacto ya existe **no** se devuelve la tarjeta (evita suplantación): el barbero la vincula con un QR temporal firmado.
- **Tarjeta web PWA** `/c/{id}`: sellos animados, QR dinámico que rota cada 30 s, se actualiza sola al recibir un sello, offline, botón de compartir referido.
- **Apple Wallet**: `.pkpass` firmado (storeCard) con strip de sellos generado en servidor, reverso con horario/dirección/reserva/teléfono, QR, geolocalización y web service completo + push APNs.
- **Google Wallet**: clase por barbería, objeto por cliente, enlace «Guardar» con JWT, actualizaciones y mensajes con notificación.
- **Sellado**: escáner de cámara (BarcodeDetector / html5-qrcode). Solo QR.
- **Panel de empresa** `/empresa`: alta de barberías con enlace de acceso para el dueño, métricas por barbería, suspensión, y credenciales de Apple/Google Wallet con comprobación real.
- **Panel de la barbería** `/admin`: diseño en vivo (logo, icono, colores, sellos, premio…), clientes con buscador e historial, +1/−1/canjear, métricas y gráfico, promociones push, equipo de barberos.
- **Antifraude**: tokens HMAC de un solo uso, cooldown configurable, idempotencia, confirmación para QR estáticos, aislamiento por barbería.

## Puesta en marcha en local (Laravel Herd, Windows/Mac)
```powershell
cd barberpass
composer install
npm install
copy .env.example .env        # (cp en Mac/Linux) y revisa APP_URL=https://barberpass.test
php artisan key:generate
php artisan migrate           # la plataforma arranca vacía: no hay datos inventados
npm run build                 # o "npm run dev" mientras desarrollas
herd link barberpass          # si la carpeta no está ya dentro de un path de Herd
herd secure barberpass        # HTTPS: necesario para la cámara y el service worker
```
En dos terminales aparte, mientras desarrollas:
```powershell
php artisan queue:work --tries=3     # sincronización con Apple/Google Wallet
php artisan schedule:work            # recordatorios diarios
```
Crea tu acceso de administrador de la empresa (muestra un enlace para elegir tu contraseña):
```powershell
php artisan barberpass:create-admin tu@email.com --name="Tu nombre"
```
Después entra en https://barberpass.test/empresa, configura las Wallets y crea las barberías.
(También existe `php artisan barberpass:create-shop slug "Nombre" dueno@email.com` para crearlas por consola.)

### Probar desde el móvil
La cámara del móvil necesita HTTPS con un certificado en el que confíe el
teléfono. Lo más sencillo: `herd share` (Expose) o ngrok, y poner esa URL en `APP_URL`.
Apple y Google también necesitan esa URL pública para actualizar los pases.

## Tests y calidad
```powershell
php artisan test      # ~300 tests: sellado, cooldown, idempotencia, card_full, canje, tokens, Wallet, acceso con contraseña, aislamiento...
vendor/bin/pint       # estilo de código
```
Los tests de Wallet generan certificados **autofirmados temporales** y simulan Apple/Google con `Http::fake()`; nunca usan credenciales reales.

## Despliegue (producción)
1. Servidor con PHP 8.4+ (`openssl`, `gd`, `zip`, `intl`, `pdo_mysql`/`pdo_pgsql`), cURL con HTTP/2, Nginx, HTTPS válido (Let's Encrypt).
2. `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://tu-dominio`, BD MySQL/PostgreSQL, `SESSION_SECURE_COOKIE=true`, `TRUSTED_PROXIES` si hay CDN/balanceador.
3. `composer install --no-dev -o`, `npm ci && npm run build`, `php artisan migrate --force`, `php artisan config:cache route:cache view:cache`.
4. Supervisor para `php artisan queue:work --tries=3 --max-time=3600` y cron `* * * * * php artisan schedule:run`.
5. Credenciales de Wallet: súbelas en `/empresa/wallet` (se guardan cifradas con `APP_KEY`) o por `.env` (ver `docs/CERTIFICADOS.md`). **Apple y Google solo funcionan con un dominio público HTTPS**: en `barberpass.test` las tarjetas de Wallet no se pueden generar para clientes reales.
6. Copias de seguridad de la base de datos y de `storage/app/private/brands` (logos).

## Checklist de seguridad
- [x] Sin registro público; accesos por enlace firmado de un solo uso (7 días) creados por la empresa o el dueño. Login con rate limiting.
- [x] Panel de empresa solo para administradores de la plataforma; barberías suspendibles.
- [x] Credenciales de Wallet cifradas en BD; certificado validado contra Apple WWDR G4 y APNs.
- [x] Policies + `staff` middleware: cada barbería solo ve y toca sus clientes/tarjetas (tests de aislamiento).
- [x] CSRF en formularios y peticiones `fetch`; el web service de Apple usa su propio token HMAC.
- [x] Tokens QR HMAC-SHA256 con clave por pase, ventana de 30 s, `hash_equals`, un solo uso (idempotencia).
- [x] Rate limiting en alta, acceso «Ver mi tarjeta», tarjeta, token, escáner, web service de Apple y promos.
- [x] Cabeceras: CSP con nonce, `X-Content-Type-Options`, `X-Frame-Options: DENY`, HSTS (en HTTPS), `Permissions-Policy: camera=(self)`, `Referrer-Policy`.
- [x] Subidas validadas con `getimagesize` + re-codificación PNG con GD (≤ 1 MB, ≤ 4096 px), guardadas fuera de `public/`.
- [x] Cookie de tarjeta httpOnly, cifrada y `SameSite=Lax`; sesiones cifradas.
- [x] Sin secretos en el repo: `.env` y `storage/certs/` ignorados; no se loguean tokens ni push tokens.
- [x] Sin dependencias de CDN (CSP estricta, RGPD); fuentes del sistema.
- [ ] En producción: `APP_DEBUG=false`, renovar el certificado de Apple cada año. Rotar `APP_KEY` **invalida** los QR, los tokens de Apple y las credenciales de Wallet guardadas (habría que volver a subirlas).
- [ ] Redactar el aviso legal/privacidad definitivo de cada barbería (hay una plantilla en `/privacidad`).

## Licencia
© 2026 Adrianhp2404. **Todos los derechos reservados.** El código se publica solo para consulta;
no se concede permiso para copiarlo, modificarlo, distribuirlo ni usarlo comercialmente. Ver [`LICENSE`](LICENSE).
