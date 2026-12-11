<?php

use Illuminate\Support\Facades\Schedule;

// Recordatorios a clientes que llevan tiempo sin venir (push en Wallet).
Schedule::command('barberpass:send-reminders')->dailyAt('11:00')->withoutOverlapping();

// Recordatorio por correo de las citas de mañana (idempotente; también lo lanzan el cron externo y el disparador perezoso).
Schedule::command('barberpass:booking-reminders')->everyFifteenMinutes()->withoutOverlapping();

// Limpieza de registros caducados y trabajos fallidos antiguos.
Schedule::command('model:prune')->daily();
Schedule::command('queue:prune-failed --hours=168')->daily();
