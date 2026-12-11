# Calendario

Se ha retirado toda la integración con calendarios externos: feeds ICS privados, Google Calendar
(OAuth y cuenta de servicio) para el personal, y el enlace «Añadir a Google Calendar» / descarga `.ics`
de la página de cita del cliente.

La migración `2026_12_14_000001_remove_staff_calendar_sync` elimina las tablas `calendar_feeds` y
`google_calendar_connections`, las columnas `google_oauth_*` de `wallet_settings`, `google_calendar_*` de
`barbershops`/`users` y `google_event_id`/`google_sync_*` de `bookings`. `down()` recrea la estructura vacía.
