# Correo saliente (recuperar contraseña)

BarberPass envía correos (enlace para restablecer la contraseña y aviso de «tu contraseña ha cambiado») por SMTP.
Las credenciales se escriben en el panel de empresa, **no** en el `.env` del servidor.

## 1. Crear el buzón en IONOS

1. Entra en IONOS → **Email** → **Crear buzón** (o «Añadir cuenta de correo»).
2. Dominio: el subdominio que uses, p. ej. `tarjetas.example.com`. Buzón: `no-reply@tarjetas.example.com`.
3. Elige una contraseña larga y guárdala en tu gestor de contraseñas.

## 2. Rellenar el formulario

Entra en BarberPass con tu usuario de empresa → **Correo** (`/empresa/correo`):

| Campo | Valor |
|---|---|
| Servidor SMTP | `smtp.ionos.es` |
| Puerto | `587` |
| Cifrado | TLS |
| Usuario | la dirección completa del buzón: `no-reply@tarjetas.example.com` |
| Contraseña | la del buzón (se guarda cifrada y no se vuelve a mostrar; en blanco = conservar) |
| Remitente (email) | `no-reply@tarjetas.example.com` (normalmente igual que el usuario) |
| Remitente (nombre) | `BarberPass` |

Alternativa: puerto `465` con cifrado SSL.

## 3. Enviar el correo de prueba

Pulsa **Enviar correo de prueba**: llega a tu propio email. Si falla, se muestra el error del servidor (sin secretos).
Errores típicos: contraseña incorrecta, usuario sin el dominio completo, o remitente distinto del buzón (IONOS lo rechaza).
Mientras no haya SMTP completo, el panel muestra el aviso «Los correos (recuperar contraseña) no se envían hasta configurar el SMTP».

## 4. SPF, DKIM y DMARC (para que no caiga en spam)

Si usas un subdominio, los registros DNS se ponen **en ese subdominio** (IONOS → Dominios → DNS del dominio):

- **SPF**: IONOS suele añadirlo automáticamente al crear buzones. Comprueba que existe un TXT en `tarjetas.example.com` con `v=spf1 include:_spf-eu.ionos.com ~all` (o el que indique IONOS). Debe haber **un solo** registro SPF.
- **DKIM**: actívalo en IONOS (Email → ajustes del dominio → DKIM). IONOS te indica o crea los registros CNAME/TXT (`...._domainkey.tarjetas.example.com`).
- **DMARC**: crea un TXT en `_dmarc.tarjetas.example.com` con `v=DMARC1; p=none; rua=mailto:no-reply@tarjetas.example.com`. Empieza con `p=none` (solo informes); cuando todo llegue bien durante unas semanas, sube a `p=quarantine`.

Comprueba el resultado enviando una prueba a una cuenta de Gmail → «Mostrar original»: SPF, DKIM y DMARC deben decir PASS.

## Notas de seguridad

- Con `MAIL_MAILER=log` (valor del `.env` si no hay SMTP en el panel) los correos se escriben en `storage/logs`, **incluido el enlace con el token**. Configura el SMTP del panel y no dejes ese log accesible.
- El enlace de recuperación caduca a los 30 minutos y solo vale una vez. Siempre se muestra el mismo mensaje exista o no la cuenta.
- Los clientes finales (teléfono + contraseña) no tienen correo: no usan este flujo.

## Recordatorios de citas

Al confirmar, cambiar o cancelar una cita con email, el cliente recibe un correo (con botón «Añadir a Google Calendar» y el `.ics` adjunto). El día antes (entre 20 y 28 h antes de la cita) recibe un recordatorio. Solo se envía si hay SMTP configurado (panel o `.env` con un mailer distinto de `log`); un fallo de correo nunca rompe una reserva. El cliente puede darse de baja de los recordatorios de su cita con el enlace del pie.

El comando `php artisan barberpass:booking-reminders` es idempotente (cada cita se «reclama» antes de enviar), así que puede lanzarse desde varios sitios a la vez. IONOS compartido no tiene cron garantizado, por eso hay varios disparadores:

1. **Disparador perezoso (automático):** cada petición web, como mucho cada 10 minutos, lanza los recordatorios después de responder. Funciona solo si hay visitas. Se desactiva con `BARBERPASS_LAZY_SCHEDULER=false`.
2. **Endpoint externo (recomendado):** `POST https://tarjetas.example.com/cron/run` con la cabecera `X-Cron-Token`. Lo llama el workflow `.github/workflows/cron.yml` cada 15 minutos.
3. **Cron real (si lo hay):** `* * * * * php artisan schedule:run` ejecuta `barberpass:booking-reminders` cada 15 min.

### Configurar el secreto en GitHub

1. Entra en `/empresa/correo` (panel de empresa): en «Recordatorios de citas (disparador)» pulsa **Copiar token** (se genera solo la primera vez; **Regenerar** crea uno nuevo e invalida el anterior).
2. En GitHub: repositorio → Settings → Secrets and variables → Actions → New repository secret → nombre `CRON_TOKEN`, valor = el token copiado.
3. Pestaña Actions → «Recordatorios de citas» → Run workflow para probar (debe terminar en verde). Si el secreto está vacío, el workflow se omite sin error.

Respuestas del endpoint: `204` correcto, `401` sin cabecera, `403` token incorrecto; máximo 10 llamadas por minuto.