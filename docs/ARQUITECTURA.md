# Arquitectura de BarberPass

## Stack
| Capa | Elección | Motivo |
|---|---|---|
| Backend | Laravel 13 + PHP 8.4/8.6 | Colas, scheduler, policies, rate limiting y tests integrados |
| Front panel | Blade + Alpine.js + Tailwind (Breeze) | Sin SPA: rápido de cargar en el móvil del barbero |
| Front cliente | Blade + JS mínimo (Vite) + Service Worker | PWA ligera, carga < 1 s |
| BD | SQLite en local; MySQL/PostgreSQL en producción | Sin SQL específico de motor (agregaciones de fechas en PHP) |
| Colas | driver `database` | Push a APNs y Google sin bloquear la petición |
| Apple Wallet | Firma CMS propia (`openssl_cms_sign` + `ZipArchive`) | Sin dependencias externas; ~150 líneas auditables |
| Google Wallet | REST + JWT RS256 firmado con `openssl_sign` | Evita `google/apiclient` (muy pesado) |
| Imágenes | GD (strip de sellos, iconos, re-codificación de subidas) | Disponible en cualquier hosting |
| QR | `qrcode` (generación) y `html5-qrcode` (lectura fallback), empaquetados con Vite | Nada se carga de CDNs |

## Modelo de datos
```
barbershops 1─┬─* users (role owner|barber)
              ├─* customers 1──1 passes 1──* transactions
              └─* passes *──* apple_devices (apple_registrations)
```
- **barbershops**: marca blanca (colores, logo/icono en disco privado, nº sellos
  4-12, premio, cooldown, bonus de referido, días de recordatorio, reverso,
  lat/lng).
- **customers**: nombre + teléfono **o** email. Únicos por barbería
  (`unique(barbershop_id, phone)` y `unique(barbershop_id, email)`), con fecha de consentimiento.
- **passes**: `public_id` (128 bits hex, serial de Apple y id de Google),
  `stamps`, `total_stamps`, `rewards_redeemed`, `last_stamp_at`,
  `last_reminder_at`, `referral_code`, `referred_by`, `message`, `version`.
- **transactions**: libro de movimientos (`stamp|adjust|redeem|referral_bonus`,
  método `scanner|manual|referral`; los registros antiguos pueden tener `nfc_tag|web_nfc`, que se muestran como «NFC (antiguo)», `delta`, `staff_id`, `note`)
  con `idempotency_key` **única**.
- **apple_devices / apple_registrations**: web service de PassKit.

## Reglas de sellado (`App\Services\Stamps\StampService`)
Todo cambio de un pase ocurre en `DB::transaction` con `lockForUpdate` sobre la fila:
1. **Idempotencia**: si la `idempotency_key` ya existe, devuelve el resultado
   previo sin duplicar (y rechaza reutilizarla con otro pase).
2. **Tope**: con `stamps >= stamps_required` → error `card_full`.
3. **Cooldown** (`cooldown_hours`, por defecto 12 h) → error `cooldown` con `retry_at`.
   Los ajustes manuales y los bonus de referido lo ignoran (pero respetan el tope).
4. Al completar → `just_completed`, aviso en el panel y texto «¡Tarjeta completa!» en el pase.
5. **Canje**: solo con la tarjeta completa; `stamps = 0`, `rewards_redeemed++`.
6. Cada cambio sube `version` y encola (tras el commit) `PushApplePassUpdate`
   y `SyncGooglePass`, solo si hay credenciales configuradas.

## Tokens del QR (`App\Services\PassTokenService`)
`BP1.{public_id}.{ventana}.{mac}` con
`mac = HMAC-SHA256(clave_pase, public_id.ventana)` truncado a 22 caracteres base64url,
`clave_pase = HMAC(HMAC(APP_KEY, 'barberpass-tokens-v1'), 'pass:'+public_id)` y comparación con `hash_equals`.
- **Dinámico** (tarjeta web): ventana = `floor(time/30)`; se aceptan la actual y la
  anterior (≤ 60 s). La clave de idempotencia es `scan:{pase}:{ventana}` → un solo
  sello efectivo por código mostrado. El endpoint que entrega el token exige la
  cookie httpOnly del navegador dueño de la tarjeta.
- **Estático** (Apple/Google Wallet): ventana `0`, mac sobre `static`.
  El escáner **no sella solo**: muestra nombre y progreso y pide confirmación.

### Limitación honesta del QR de Wallet
Apple y Google Wallet **no permiten un QR que cambie cada 30 s** sin enviar un push
por cada cambio (inviable). El QR del pase es por tanto fijo: una captura de
pantalla compartida podría usarse. Mitigaciones: confirmación del barbero (que ve
el nombre del cliente), cooldown entre sellos, historial auditable y la tarjeta web
con QR dinámico como alternativa más segura.

## Sellado: solo por QR
El barbero abre el escáner del panel y apunta con la cámara al QR de la tarjeta del
cliente (Wallet o tarjeta web). Funciona en cualquier móvil (iOS y Android) con
`BarcodeDetector` nativo o `html5-qrcode`. El NFC se retiró (migración
`2026_12_09_000012_remove_nfc`): no funcionaba en iPhone desde la web y complicaba el uso.

## Referidos (antifraude)
El invitado recibe `referral_bonus` sellos al registrarse con `?ref=CODIGO`. Quien
invita recibe los suyos **cuando el invitado hace su primera visita real** (primer
sello), así no se pueden fabricar sellos registrando amigos inventados.

## Notificaciones
- **Apple**: push vacío a APNs → el iPhone descarga el pase nuevo → si cambia un campo
  con `changeMessage` (sellos, estado, mensaje de promo) se muestra en la pantalla
  de bloqueo. Geofencing con `locations` + `relevantText`.
- **Google**: `PATCH` del `loyaltyObject` y `addMessage` (`TEXT_AND_NOTIFY`).
- **Recordatorios**: `barberpass:send-reminders` (diario 11:00) para pases sin sello
  en `reminder_days` días y sin recordatorio desde su última visita.
