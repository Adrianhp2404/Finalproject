{{-- Horas libres agrupadas en Mañana / Tarde (Alpine: bookingFlow). --}}
<p x-show="timesLoading" class="mt-3 text-sm text-stone-500" role="status">Buscando horas…</p>
<div x-show="timesLoading" class="mt-3 grid grid-cols-4 gap-2" aria-hidden="true">
    <template x-for="n in 8" :key="n"><span class="pb-skel h-11 rounded-full"></span></template>
</div>
<p x-show="failed" class="mt-3 text-sm text-red-700" role="alert">No se han podido cargar las horas. Vuelve atrás e inténtalo de nuevo.</p>
<p x-show="!timesLoading && !failed && times.length === 0" class="mt-3 rounded-xl bg-stone-50 p-3 text-sm text-stone-600">Ese día se ha llenado. Vuelve atrás y elige otro.</p>

<template x-for="g in timeGroups" :key="g.key">
    <div class="mt-4">
        <p class="pb-group">
            <svg x-show="g.key === 'am'" viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 3v2M12 19v2M3 12h2M19 12h2M5.6 5.6l1.4 1.4M17 17l1.4 1.4M5.6 18.4 7 17M17 7l1.4-1.4"/></svg>
            <svg x-show="g.key === 'pm'" viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 18a5 5 0 0 0-10 0M12 9V7M4.2 11.2l1.4 1.4M18.4 12.6l1.4-1.4M2 18h20M16 5l-4 4-4-4"/></svg>
            <span x-text="g.label"></span>
            <span class="pb-group__n" x-text="g.items.length"></span>
        </p>
        <div class="mt-2 grid grid-cols-4 gap-2">
            <template x-for="it in g.items" :key="it.t">
                <button type="button" @click="pickTime(it.t)" class="pb-pill pb-in" :class="time === it.t ? 'is-selected' : ''" :style="'--i:' + it.i" :aria-pressed="time === it.t ? 'true' : 'false'" x-text="it.t"></button>
            </template>
        </div>
    </div>
</template>
