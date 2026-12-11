<x-app-layout>
    <x-slot name="title">Equipo para reservas</x-slot>
    <x-slot name="header"><h2>Reservas · Equipo</h2></x-slot>

    <div class="py-6">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            @include('admin.booking._nav', ['active' => 'staff'])
            <p class="text-sm text-chrome-600">Activa «acepta citas» en cada barbero (y en ti, si también cortas), asígnale servicios y define su horario.</p>
            <ul class="bp-panel divide-y divide-chrome-100">
                @foreach ($members as $m)
                    <li class="flex items-center justify-between gap-3 p-4 text-sm">
                        <div>
                            <p class="font-medium">{{ $m->name }} <span class="ml-1 rounded bg-floor px-1.5 py-0.5 text-xs">{{ $m->isOwner() ? 'Dueño' : 'Barbero' }}</span></p>
                            <p class="text-chrome-500">{{ $m->accepts_bookings ? 'Acepta citas' : 'No acepta citas' }} · {{ $m->services_count }} servicio(s)</p>
                        </div>
                        <a href="{{ route('admin.booking.staff.edit', $m) }}" class="bp-btn-ghost !px-3 !py-1.5 !text-xs">Configurar</a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</x-app-layout>
