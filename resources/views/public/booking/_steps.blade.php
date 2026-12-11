{{-- Progreso: puntos numerados unidos por una barra que se rellena al avanzar (Alpine: bookingFlow). --}}
<ol class="pb-steps" aria-label="Pasos de la reserva">
    <template x-for="(label, i) in stepLabels" :key="label">
        <li class="pb-steps__item" :class="i < stepPos ? 'is-done' : (i === stepPos ? 'is-current' : '')" :aria-current="i === stepPos ? 'step' : null">
            <span class="pb-steps__bar" x-show="i > 0" aria-hidden="true"><span :style="'transform: scaleX(' + (i <= stepPos ? 1 : 0) + ')'"></span></span>
            <span class="pb-steps__dot" aria-hidden="true">
                <span x-show="i >= stepPos" x-text="i + 1"></span>
                <svg x-show="i < stepPos" viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
            </span>
            <span class="pb-steps__label" x-text="label"></span>
            <span class="sr-only" x-text="i < stepPos ? '(hecho)' : (i === stepPos ? '(paso actual)' : '')"></span>
        </li>
    </template>
</ol>
