# Certificados y cuentas para Apple Wallet y Google Wallet

**Lo más fácil: súbelas desde el panel de empresa → Wallets** (`/empresa/wallet`).
Allí puedes subir el `.p12` tal cual (sin convertir nada) y el JSON de Google; el
panel valida el certificado contra Apple WWDR G4 (ya incluido en el proyecto),
comprueba la conexión real con Apple (APNs) y con la API de Google, y guarda todo
cifrado. La alternativa por `.env` sigue disponible.

BarberPass **funciona sin estas credenciales** (tarjeta web PWA con QR dinámico),
pero los botones «Añadir a Apple/Google Wallet», las notificaciones push y la
geolocalización del pase solo se activan cuando las configuras en el `.env`.
Mientras falten, esos endpoints responden **503** con un mensaje claro.

> ⚠️ Guarda todos los ficheros en `storage/certs/` (ignorado por git) o fuera del
> proyecto. Nunca en `public/` ni en el repositorio. Permisos de lectura solo
> para el usuario del servidor web.

---

## 1. Apple Wallet (.pkpass)

### Qué necesitas
| Elemento | Dónde | Coste |
|---|---|---|
| Cuenta **Apple Developer Program** | developer.apple.com/programs | 99 USD/año |
| **Team ID** (10 caracteres) | Membership details | — |
| **Pass Type ID** (p. ej. `pass.es.tubarberia.fidelidad`) | Certificates, IDs & Profiles → Identifiers → Pass Type IDs | — |
| **Certificado del Pass Type ID** (.cer → .p12 → PEM) | En el propio Pass Type ID → *Create Certificate* | — |
| **Apple WWDR G4** (certificado intermedio) | apple.com/certificateauthority → *Worldwide Developer Relations - G4* | — |

### Pasos
1. **Crea el Pass Type ID**: Identifiers → `+` → *Pass Type IDs* → descripción y
   identificador `pass.<dominio-invertido>.<nombre>`.
2. **Genera un CSR** (en Mac con *Acceso a Llaveros → Asistente de certificados →
   Solicitar un certificado de una autoridad*, o con OpenSSL):
   ```bash
   openssl req -new -newkey rsa:2048 -nodes -keyout pass_key.pem -out pass.csr -subj "/CN=BarberPass/C=ES"
   ```
3. En el Pass Type ID → *Create Certificate* → sube `pass.csr` → descarga `pass.cer`.
4. **Convierte a PEM**:
   ```bash
   openssl x509 -inform DER -in pass.cer -out pass_cert.pem
   # Si exportaste un .p12 desde el Llavero en lugar de usar el CSR anterior:
   openssl pkcs12 -in Certificados.p12 -clcerts -nokeys -out pass_cert.pem -legacy
   openssl pkcs12 -in Certificados.p12 -nocerts -out pass_key.pem -legacy   # pedirá una contraseña -> APPLE_PASS_KEY_PASSWORD
   ```
5. **WWDR G4** ya viene incluido (`resources/certs/AppleWWDRCAG4.pem`, descargado de
   apple.com/certificateauthority, válido hasta 2030).
6. **Opción panel**: en `/empresa/wallet` sube el `.p12` (o `pass.cer` + `pass_key.pem`) y su contraseña. Fin.
   **Opción .env**: copia `pass_cert.pem` y `pass_key.pem` a `storage/certs/` y rellena:
   ```dotenv
   APPLE_PASS_TYPE_ID=pass.es.tubarberia.fidelidad
   APPLE_TEAM_ID=ABCDE12345
   APPLE_PASS_CERT_PATH=storage/certs/pass_cert.pem
   APPLE_PASS_KEY_PATH=storage/certs/pass_key.pem
   APPLE_PASS_KEY_PASSWORD=          # vacío si la clave no tiene contraseña
   APPLE_APNS_HOST=https://api.push.apple.com
   ```
7. El certificado del pase **caduca cada año**: renuévalo antes o los pases dejarán
   de actualizarse.

### Requisitos del servidor para Apple
- **HTTPS público con certificado válido** en `APP_URL` (Apple llama a
  `APP_URL/wallet/apple/v1/...` para registrar dispositivos y descargar pases
  actualizados). En local con `barberpass.test` Apple **no** puede llegar: para
  probar las actualizaciones usa un túnel (`herd share` / Expose, ngrok) y pon esa
  URL en `APP_URL`.
- PHP con `openssl`, `zip`, `gd` y cURL con **HTTP/2** (para APNs).
- Un **worker de colas** activo (`php artisan queue:work`): los push a APNs se
  envían en segundo plano.

---

## 2. Google Wallet

### Qué necesitas
| Elemento | Dónde | Coste |
|---|---|---|
| Proyecto de **Google Cloud** | console.cloud.google.com | Gratis |
| **Google Wallet API** habilitada | APIs y servicios → Biblioteca | Gratis |
| **Cuenta de servicio** + clave JSON | IAM → Cuentas de servicio | Gratis |
| **Issuer ID** | pay.google.com/business/console → Google Wallet API | Gratis |

### Pasos
1. Crea (o elige) un proyecto en Google Cloud y **habilita «Google Wallet API»**.
2. **IAM → Cuentas de servicio → Crear**. Después: *Claves → Añadir clave → JSON*.
   Guarda el fichero como `storage/certs/google-wallet-sa.json`.
3. En **Google Pay & Wallet Console** (pay.google.com/business/console) crea el
   perfil de emisor (*Issuer*). Copia el **Issuer ID** (número largo).
4. En la consola → *Google Wallet API* → **Usuarios** → invita el email de la
   cuenta de servicio (`...@...iam.gserviceaccount.com`) con rol *Desarrollador*.
5. **Opción panel**: en `/empresa/wallet` escribe el Issuer ID y sube el JSON. **Opción .env**:
   ```dotenv
   GOOGLE_WALLET_ISSUER_ID=3388000000012345678
   GOOGLE_WALLET_SERVICE_ACCOUNT_PATH=storage/certs/google-wallet-sa.json
   GOOGLE_WALLET_CLASS_PREFIX=barberpass_
   ```

### Modo demo vs. producción
- Recién creado, el emisor está en **modo demo**: solo las cuentas de Google que
  añadas como *usuarios de prueba* en la consola pueden guardar pases (verán la
  marca «[TEST ONLY]»).
- Para que cualquier cliente pueda guardarlos, solicita **acceso de publicación**
  en la consola (Google revisa la clase de fidelidad: nombre, logo, colores). Las
  clases se crean con `reviewStatus: UNDER_REVIEW`.
- Las imágenes (logo e imagen de sellos) deben ser **URLs HTTPS públicas**: Google
  las descarga desde `APP_URL/brand/...` y `APP_URL/strip/...`. En local no puede
  acceder a `barberpass.test`; usa un túnel o el entorno de producción.
- Google limita los mensajes con notificación (`TEXT_AND_NOTIFY`) a **3 por pase
  cada 24 h**.

---

## 3. Comprobación rápida
```bash
php artisan tinker --execute="dump(app(App\Services\Wallet\AppleWalletConfig::class)->isConfigured(), app(App\Services\Wallet\GoogleWalletService::class)->isConfigured());"
```
Debe mostrar `true` / `true`. Después abre una tarjeta (`/c/{id}`) desde un iPhone
o un Android y pulsa el botón de Wallet.
