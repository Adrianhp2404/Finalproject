{{-- Calendario mensual (Alpine: bookingFlow). Cada día se pinta con su disponibilidad real. --}}
<div class="pb-cal mt-3">
    <div class="flex items-center justify-between gap-2">
        <button type="button" @click="prevMonth()" :disabled="!canPrev" aria-label="Mes anterior" class="pb-nav">
            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
        </button>
        <h3 x-ref="label" class="font-display text-2xl font-extrabold uppercase leading-none tracking-wide first-letter:uppercase" x-text="monthLabel" aria-live="polite"></h3>
        <button type="button" @click="nextMonth()" :disabled="!canNext" aria-label="Mes siguiente" class="pb-nav">
            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
        </button>
    </div>

    <div class="mt-4 grid grid-cols-7 gap-1.5 text-center text-xs font-bold uppercase tracking-wider text-stone-500" aria-hidden="true">
        <template x-for="w in weekdays" :key="w"><span x-text="w"></span></template>
    </div>

    <div class="overflow-hidden">
        <div x-ref="grid" class="mt-1.5 grid grid-cols-7 gap-1.5" :aria-busy="loading ? 'true' : 'false'">
            <template x-for="c in cells" :key="c.key">
                <div>
                    <template x-if="c.blank"><span class="block min-h-[52px]"></span></template>
                    <template x-if="!c.blank">
                        <button type="button" :aria-label="c.aria" :aria-disabled="c.selectable ? 'false' : 'true'" :aria-current="c.today ? 'date' : null"
                                @click="c.selectable && pickDate(c.date)" :class="c.cls">
                            <span class="pb-day__n" x-text="c.day"></span>
                            <span class="pb-day__dot" aria-hidden="true"></span>
                            <span class="pb-day__hint" aria-hidden="true" x-text="c.hint"></span>
                        </button>
                    </template>
                </div>
            </template>
        </div>
    </div>

    <p x-show="loading" class="mt-3 text-sm text-stone-500" role="status">Buscando huecos…</p>
    <p x-show="failed" x-cloak class="mt-3 text-sm text-red-700" role="alert">No se han podido cargar los huecos. Recarga la página.</p>

    <ul class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-stone-700" aria-label="Leyenda">
        <li class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-emerald-600" aria-hidden="true"></span> Libre</li>
        <li class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-amber-500" aria-hidden="true"></span> Pocas horas</li>
        <li class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-red-600" aria-hidden="true"></span> Completo</li>
        <li class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-stone-300" aria-hidden="true"></span> No disponible</li>
    </ul>
</div>
