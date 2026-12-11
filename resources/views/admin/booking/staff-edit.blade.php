<x-app-layout>
    <x-slot name="title">{{ $member->name }}</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between"><h2>{{ $member->name }}</h2><a href="{{ route('admin.booking.staff.index') }}" class="text-sm underline">← Equipo</a></div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <form method="POST" action="{{ route('admin.booking.staff.update', $member) }}" class="bp-panel space-y-4 p-5">
                @csrf @method('PUT')
                <h3 class="bp-h">Citas y servicios</h3>
                <label class="flex items-center gap-2 text-sm font-medium">
                    <input type="checkbox" name="accepts_bookings" value="1" @checked($member->accepts_bookings) class="rounded border-chrome-300 text-vinyl-700 focus:ring-vinyl-500"> Acepta citas
                </label>
                <fieldset class="space-y-1 text-sm">
                    <legend class="font-medium">Servicios que realiza</legend>
                    @forelse ($services as $s)
                        <label class="flex items-center gap-2"><input type="checkbox" name="services[]" value="{{ $s->id }}" @checked(in_array($s->id, $selected, true)) class="rounded border-chrome-300 text-vinyl-700 focus:ring-vinyl-500"> {{ $s->name }} <span class="text-chrome-500">({{ $s->duration_minutes }} min)</span></label>
                    @empty
                        <p class="text-chrome-500">Primero crea servicios en la pestaña «Servicios».</p>
                    @endforelse
                </fieldset>
                <x-primary-button>Guardar</x-primary-button>
            </form>

            <form method="POST" action="{{ route('admin.booking.staff.schedule', $member) }}" class="bp-panel space-y-4 p-5" x-data="scheduleEditor(@js($schedule))">
                @csrf @method('PUT')
                <h3 class="bp-h">Horario semanal</h3>
                <p class="text-sm text-chrome-600">Puedes poner varias franjas al día (p. ej. 10:00–14:00 y 16:00–20:00). Un día sin franjas es de descanso. Horas en {{ $shop->bookingTimezone() }}.</p>
                <x-input-error :messages="$errors->get('schedule')" />
                @foreach ($weekdays as $n => $label)
                    <div class="border-t border-chrome-100 pt-3 first:border-0 first:pt-0">
                        <div class="flex items-center justify-between"><p class="text-sm font-semibold">{{ $label }}</p>
                            <button type="button" @click="add({{ $n }})" class="text-xs font-semibold text-vinyl-700 underline">+ Añadir franja</button></div>
                        <p x-show="days[{{ $n }}].length === 0" class="text-xs text-chrome-500">Descanso</p>
                        <template x-for="(r, i) in days[{{ $n }}]" :key="i">
                            <div class="mt-2 flex items-center gap-2">
                                <input type="time" step="300" required class="bp-input" x-model="r.start" :name="'schedule[{{ $n }}][' + i + '][start]'">
                                <span>–</span>
                                <input type="time" step="300" required class="bp-input" x-model="r.end" :name="'schedule[{{ $n }}][' + i + '][end]'">
                                <button type="button" @click="remove({{ $n }}, i)" class="text-sm text-vinyl-700" aria-label="Quitar franja">✕</button>
                            </div>
                        </template>
                    </div>
                @endforeach
                <x-primary-button>Guardar horario</x-primary-button>
            </form>

            <section class="bp-panel space-y-4 p-5">
                <h3 class="bp-h">Ausencias</h3>
                <p class="text-sm text-chrome-600">Vacaciones, días libres o descansos puntuales. No se podrá reservar con {{ $member->name }} en ese tiempo.</p>
                <ul class="divide-y divide-chrome-100 text-sm">
                    @forelse ($timeOff as $o)
                        <li class="flex items-center justify-between gap-3 py-2">
                            <span>{{ $o['from'] }} → {{ $o['to'] }} @if ($o['note'])<span class="text-chrome-500">· {{ $o['note'] }}</span>@endif</span>
                            <form method="POST" action="{{ route('admin.booking.staff.timeoff.destroy', [$member, $o['id']]) }}">@csrf @method('DELETE')<button class="text-vinyl-700 underline">Quitar</button></form>
                        </li>
                    @empty
                        <li class="py-2 text-chrome-500">Sin ausencias programadas.</li>
                    @endforelse
                </ul>
                <form method="POST" action="{{ route('admin.booking.staff.timeoff.store', $member) }}" class="grid gap-3 border-t border-chrome-100 pt-4 sm:grid-cols-2">
                    @csrf
                    <div><x-input-label for="to_from" value="Desde" /><x-text-input id="to_from" name="starts_at" type="datetime-local" class="mt-1 block w-full" :value="old('starts_at')" required /><x-input-error :messages="$errors->get('starts_at')" class="mt-1" /></div>
                    <div><x-input-label for="to_to" value="Hasta" /><x-text-input id="to_to" name="ends_at" type="datetime-local" class="mt-1 block w-full" :value="old('ends_at')" required /><x-input-error :messages="$errors->get('ends_at')" class="mt-1" /></div>
                    <div class="sm:col-span-2"><x-input-label for="to_note" value="Motivo (opcional)" /><x-text-input id="to_note" name="note" maxlength="120" class="mt-1 block w-full" :value="old('note')" /></div>
                    <div class="sm:col-span-2"><x-primary-button>Añadir ausencia</x-primary-button></div>
                </form>
            </section>
        </div>
    </div>
</x-app-layout>
