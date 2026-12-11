{{-- Resumen de la reserva con enlaces para editar cada paso (Alpine: bookingFlow). --}}
<dl class="pb-summary">
    <div class="pb-summary__row" x-show="cfg.mode !== 'reschedule'">
        <dt><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3l12 12M18 3 6 15M6 18a3 3 0 1 0 0 .01M18 18a3 3 0 1 0 0 .01"/></svg>Servicio</dt>
        <dd><span x-text="service ? service.name : ''"></span><span class="text-stone-500" x-show="service && service.price" x-text="service ? ' · ' + service.price : ''"></span></dd>
        <button type="button" @click="step = 1" class="pb-edit" aria-label="Cambiar servicio">Cambiar</button>
    </div>
    <div class="pb-summary__row" x-show="cfg.mode !== 'reschedule' && cfg.allowStaff && needsStaffStep">
        <dt><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 20c.8-3.4 3.4-5.5 7-5.5s6.2 2.1 7 5.5"/></svg>Con</dt>
        <dd x-text="staffName"></dd>
        <button type="button" @click="step = 2" class="pb-edit" aria-label="Cambiar barbero">Cambiar</button>
    </div>
    <div class="pb-summary__row">
        <dt><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="5" width="16" height="15" rx="2.5"/><path d="M4 10h16M9 3v4M15 3v4"/></svg>Día</dt>
        <dd class="first-letter:uppercase" x-text="date ? fmtLong(date) : ''"></dd>
        <button type="button" @click="step = 3" class="pb-edit" aria-label="Cambiar día">Cambiar</button>
    </div>
    <div class="pb-summary__row">
        <dt><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg>Hora</dt>
        <dd><span class="tabular-nums" x-text="time"></span> h</dd>
        <button type="button" @click="step = 4" class="pb-edit" aria-label="Cambiar hora">Cambiar</button>
    </div>
</dl>
