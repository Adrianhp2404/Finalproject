<x-public-layout :shop="$shop" :title="'Tu cita · ' . $shop->name">
    @php
        $statusLabels = ['confirmed' => 'Confirmada', 'cancelled' => 'Cancelada', 'completed' => 'Realizada', 'no_show' => 'No asististe'];
    @endphp
    <div class="pb-hero mb-5 text-center" style="color: {{ $shop->fg_color }};">
        @if ($booking->isConfirmed())
            <svg class="pb-success" viewBox="0 0 52 52" aria-hidden="true">
                <circle class="pb-success__ring" cx="26" cy="26" r="24" fill="none" stroke="currentColor" stroke-width="3"/>
                <path class="pb-success__tick" d="M15 27l8 8 14-16" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        @endif
        <h1 class="font-display text-3xl font-extrabold uppercase leading-none">{{ $booking->isConfirmed() ? 'Tu cita está lista' : 'Tu cita' }}</h1>
        <p class="mt-1 text-sm opacity-80">{{ $shop->name }}</p>
    </div>

    @if (session('status'))
        <div class="bp-flash mb-4 rounded-xl bg-emerald-600 p-3 text-center text-sm font-medium text-white shadow" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->has('booking'))
        <div class="bp-flash mb-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-900" role="alert">{{ $errors->first('booking') }}</div>
    @endif

    <div class="pb-sheet">
        <p class="inline-block rounded-full px-3 py-1 text-xs font-semibold {{ $booking->isConfirmed() ? 'bg-emerald-100 text-emerald-800' : 'bg-stone-200 text-stone-700' }}">{{ $statusLabels[$booking->status] ?? $booking->status }}</p>
        <div class="pb-date mt-3">
            <div class="pb-date__leaf" aria-hidden="true">
                <span class="pb-date__month">{{ $start->translatedFormat('M') }}</span>
                <span class="pb-date__day">{{ $start->format('j') }}</span>
            </div>
            <div class="min-w-0">
                <p class="text-lg font-bold leading-tight first-letter:uppercase">{{ $start->translatedFormat('l j \d\e F') }}</p>
                <p class="font-display text-4xl font-extrabold leading-none tabular-nums">{{ $start->format('H:i') }}<span class="font-sans text-base font-medium text-stone-500"> – {{ $end->format('H:i') }}</span></p>
            </div>
        </div>
        <dl class="mt-4 space-y-1.5 border-t border-dashed border-stone-200 pt-4 text-sm">
            <div class="flex justify-between gap-3"><dt class="text-stone-500">Servicio</dt><dd class="text-right font-medium">{{ $booking->service_name }}</dd></div>
            @if ($booking->staff)<div class="flex justify-between gap-3"><dt class="text-stone-500">Con</dt><dd class="text-right font-medium">{{ $booking->staff->name }}</dd></div>@endif
            @if ($booking->priceLabel())<div class="flex justify-between gap-3"><dt class="text-stone-500">Precio</dt><dd class="text-right">{{ $booking->priceLabel() }}</dd></div>@endif
            <div class="flex justify-between gap-3"><dt class="text-stone-500">A nombre de</dt><dd class="text-right">{{ $booking->customer_name }}</dd></div>
            @if ($shop->address)<div class="flex justify-between gap-3"><dt class="text-stone-500">Dónde</dt><dd class="text-right">{{ $shop->address }}</dd></div>@endif
        </dl>

        @if ($booking->isConfirmed())
            <div class="mt-5 grid gap-2" x-data="{ ios: /iPhone|iPad|iPod|Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1 }">
                @if (\App\Services\Calendar\GoogleCalendarLink::applies($booking))
                    <a href="{{ \App\Services\Calendar\GoogleCalendarLink::forBooking($booking, $shop) }}" target="_blank" rel="noopener noreferrer"
                       class="block rounded-xl bg-stone-900 px-4 py-3 text-center font-semibold text-white" :class="ios ? 'order-2 !bg-stone-100 !text-stone-900' : ''">Añadir a Google Calendar</a>
                @endif
                <a href="{{ route('booking.ics', $booking->manage_token) }}" class="block rounded-xl bg-stone-100 px-4 py-3 text-center font-semibold text-stone-900" :class="ios ? 'order-1' : ''">Añadir a otro calendario (iPhone, Outlook…)</a>
            </div>
            @if ($changeable)
                <div class="mt-5 grid gap-2">
                    <a href="{{ route('booking.edit', $booking->manage_token) }}" class="block rounded-xl bg-stone-900 px-4 py-3 text-center font-semibold text-white">Cambiar hora</a>
                    <form method="POST" action="{{ route('booking.cancel', $booking->manage_token) }}">
                        @csrf
                        <button type="submit" x-data @click="if (!confirm('¿Cancelar esta cita?')) $event.preventDefault()"
                                class="w-full rounded-xl bg-stone-100 px-4 py-3 font-semibold text-red-700">Cancelar cita</button>
                    </form>
                </div>
                <p class="mt-3 text-xs text-stone-500">Puedes cambiarla o cancelarla hasta {{ $shop->booking_cancel_hours }} h antes.</p>
            @else
                <p class="mt-5 rounded-xl bg-stone-50 p-3 text-sm text-stone-600">Ya no se puede cambiar ni cancelar desde aquí (límite: {{ $shop->booking_cancel_hours }} h antes). Si no puedes venir, avisa a la barbería. @if ($shop->phone)Teléfono: <a class="underline" href="tel:{{ preg_replace('/[^\d+]/', '', $shop->phone) }}">{{ $shop->phone }}</a>@endif</p>
            @endif
        @endif

        <a href="{{ route('booking.create', $shop) }}" class="mt-4 block text-center text-sm font-semibold text-stone-600 underline">Reservar otra cita</a>
    </div>
</x-public-layout>
