<x-public-layout :shop="$shop" :title="'Cambiar cita · ' . $shop->name">
    <div class="pb-hero mb-5 text-center" style="color: {{ $shop->fg_color }};">
        <h1 class="font-display text-3xl font-extrabold uppercase leading-none">Cambiar hora</h1>
        <p class="mt-1 text-sm opacity-80">{{ $booking->service_name }} · ahora: {{ $start->translatedFormat('D j M, H:i') }}</p>
    </div>

    <div class="pb-sheet" x-data="bookingFlow(@js($config))">
        @if ($errors->has('booking'))
            <div class="mb-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-900" role="alert">{{ $errors->first('booking') }}</div>
        @endif

        @include('public.booking._steps')
        <button type="button" x-show="step > 3" x-cloak @click="back()" class="pb-back"><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg> Atrás</button>

        <section x-show="step === 3" class="pb-step">
            <h2 class="pb-title">Elige el nuevo día</h2>
            @include('public.booking._calendar')
        </section>

        <section x-show="step === 4" x-cloak class="pb-step">
            <h2 class="pb-title first-letter:uppercase" x-text="date ? fmtLong(date) : ''"></h2>
            @include('public.booking._times')
        </section>

        <section x-show="step === 5" x-cloak class="pb-step">
            <h2 class="pb-title">Nueva hora</h2>
            @include('public.booking._summary')
            <form method="POST" action="{{ route('booking.update', $booking->manage_token) }}" class="mt-4" @submit="submitting = true">
                @csrf
                <input type="hidden" name="date" :value="date">
                <input type="hidden" name="time" :value="time">
                <button type="submit" class="pb-confirm" :disabled="submitting" :aria-busy="submitting ? 'true' : 'false'"
                        style="background: {{ $shop->accent_color }}; color: {{ $shop->bg_color }};">
                    <span x-show="!submitting">Confirmar cambio</span>
                    <span x-show="submitting" x-cloak class="inline-flex items-center gap-2"><span class="pb-spinner" aria-hidden="true"></span> Guardando…</span>
                </button>
            </form>
        </section>

        <a href="{{ route('booking.show', $booking->manage_token) }}" class="mt-4 block text-center text-sm font-semibold text-stone-600 underline">Volver a mi cita</a>
    </div>
</x-public-layout>
