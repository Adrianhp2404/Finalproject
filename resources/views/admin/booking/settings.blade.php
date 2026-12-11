<x-app-layout>
    <x-slot name="title">Reservas</x-slot>
    <x-slot name="header"><h2>Reservas</h2></x-slot>

    <div class="py-6">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8">
            @include('admin.booking._nav', ['active' => 'settings'])

            <form method="POST" action="{{ route('admin.booking.settings.update') }}" class="bp-panel space-y-4 p-5">
                @csrf @method('PUT')
                <h3 class="bp-h">Ajustes de reservas</h3>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="min_notice" value="Antelación mínima (minutos)" />
                        <x-text-input id="min_notice" name="min_notice" type="number" min="0" max="10080" class="mt-1 block w-full" :value="old('min_notice', $shop->booking_min_notice)" required />
                        <x-input-error :messages="$errors->get('min_notice')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="max_days" value="Reservar hasta (días vista)" />
                        <x-text-input id="max_days" name="max_days" type="number" min="1" max="365" class="mt-1 block w-full" :value="old('max_days', $shop->booking_max_days)" required />
                        <x-input-error :messages="$errors->get('max_days')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="slot_interval" value="Intervalo entre huecos" />
                        <select id="slot_interval" name="slot_interval" class="bp-input mt-1 block w-full">
                            @foreach ([15, 30] as $m)<option value="{{ $m }}" @selected((int) old('slot_interval', $shop->booking_slot_interval) === $m)>{{ $m }} minutos</option>@endforeach
                        </select>
                        <x-input-error :messages="$errors->get('slot_interval')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="buffer" value="Descanso entre citas (minutos)" />
                        <x-text-input id="buffer" name="buffer" type="number" min="0" max="60" class="mt-1 block w-full" :value="old('buffer', $shop->booking_buffer)" required />
                        <x-input-error :messages="$errors->get('buffer')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="cancel_hours" value="Cancelar/cambiar hasta (horas antes)" />
                        <x-text-input id="cancel_hours" name="cancel_hours" type="number" min="0" max="720" class="mt-1 block w-full" :value="old('cancel_hours', $shop->booking_cancel_hours)" required />
                        <x-input-error :messages="$errors->get('cancel_hours')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="max_active_per_phone" value="Citas pendientes por teléfono (0 = sin límite)" />
                        <x-text-input id="max_active_per_phone" name="max_active_per_phone" type="number" min="0" max="20" class="mt-1 block w-full" :value="old('max_active_per_phone', $shop->booking_max_active_per_phone)" required />
                        <x-input-error :messages="$errors->get('max_active_per_phone')" class="mt-1" />
                    </div>
                </div>
                <div>
                    <x-input-label for="timezone" value="Zona horaria" />
                    <input id="timezone" name="timezone" list="timezones" class="bp-input mt-1 block w-full" value="{{ old('timezone', $shop->bookingTimezone()) }}" required>
                    <datalist id="timezones">@foreach ($timezones as $tz)<option value="{{ $tz }}">@endforeach</datalist>
                    <x-input-error :messages="$errors->get('timezone')" class="mt-1" />
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="allow_choose_staff" value="1" @checked(old('allow_choose_staff', $shop->booking_allow_choose_staff)) class="rounded border-chrome-300 text-vinyl-700 focus:ring-vinyl-500">
                    Los clientes pueden elegir barbero (si no, siempre «cualquiera»)
                </label>
                <x-primary-button>Guardar ajustes</x-primary-button>
            </form>

            <section class="bp-panel mt-6 space-y-4 p-5">
                <h3 class="bp-h">Días de cierre</h3>
                <p class="text-sm text-chrome-600">Festivos o vacaciones de toda la barbería: esos días no se puede reservar.</p>
                <ul class="divide-y divide-chrome-100 text-sm">
                    @forelse ($closures as $c)
                        <li class="flex items-center justify-between gap-3 py-2">
                            <span>{{ $c->starts_on->format('d/m/Y') }}@if ($c->ends_on->ne($c->starts_on)) – {{ $c->ends_on->format('d/m/Y') }}@endif @if ($c->note)<span class="text-chrome-500">· {{ $c->note }}</span>@endif</span>
                            <form method="POST" action="{{ route('admin.booking.closures.destroy', $c) }}" data-confirm="¿Quitar este cierre?">@csrf @method('DELETE')<button class="text-vinyl-700 underline">Quitar</button></form>
                        </li>
                    @empty
                        <li class="py-2 text-chrome-500">No hay cierres programados.</li>
                    @endforelse
                </ul>
                <form method="POST" action="{{ route('admin.booking.closures.store') }}" class="grid gap-3 border-t border-chrome-100 pt-4 sm:grid-cols-4">
                    @csrf
                    <div><x-input-label for="starts_on" value="Desde" /><x-text-input id="starts_on" name="starts_on" type="date" class="mt-1 block w-full" :value="old('starts_on')" required /><x-input-error :messages="$errors->get('starts_on')" class="mt-1" /></div>
                    <div><x-input-label for="ends_on" value="Hasta (incluido)" /><x-text-input id="ends_on" name="ends_on" type="date" class="mt-1 block w-full" :value="old('ends_on')" required /><x-input-error :messages="$errors->get('ends_on')" class="mt-1" /></div>
                    <div class="sm:col-span-2"><x-input-label for="note" value="Motivo (opcional)" /><x-text-input id="note" name="note" maxlength="120" class="mt-1 block w-full" :value="old('note')" /></div>
                    <div class="sm:col-span-4"><x-primary-button>Añadir cierre</x-primary-button></div>
                </form>
            </section>
        </div>
    </div>
</x-app-layout>
