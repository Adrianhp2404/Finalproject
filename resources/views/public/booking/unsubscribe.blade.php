<x-public-layout :shop="$shop" :title="'Recordatorios · ' . $shop->name">
    <div class="pb-sheet text-center">
        @if ($done)
            <h1 class="font-display text-2xl font-extrabold uppercase">Listo</h1>
            <p class="mt-2 text-stone-700">No te enviaremos más recordatorios de esta cita.</p>
        @else
            <h1 class="font-display text-2xl font-extrabold uppercase">¿No quieres recordatorios?</h1>
            <p class="mt-2 text-stone-700">Dejaremos de enviarte el recordatorio por correo de esta cita.</p>
            <form method="POST" action="{{ request()->fullUrl() }}" class="mt-4">
                @csrf
                <button class="block w-full rounded-xl bg-stone-900 px-4 py-3 font-semibold text-white">Sí, no enviar recordatorios</button>
            </form>
        @endif
        <a href="{{ route('booking.show', $booking->manage_token) }}" class="mt-4 block text-sm font-semibold text-stone-600 underline">Ver mi cita</a>
    </div>
</x-public-layout>
