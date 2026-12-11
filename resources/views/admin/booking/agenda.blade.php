<x-app-layout>
    <x-slot name="title">Agenda</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3"><h2>Agenda</h2>
            <div class="flex gap-4 text-sm">@if (Auth::user()->isOwner())<a href="{{ route('admin.booking.settings') }}" class="underline">Ajustes de reservas</a>@endif</div>
        </div>
    </x-slot>

    @php
        $isOwner = Auth::user()->isOwner();
        $filterParam = $staffFilter && $isOwner ? $staffFilter : null;
        $q = fn (array $extra = []) => array_filter(array_merge(['fecha' => $day->format('Y-m-d'), 'barbero' => $filterParam], $extra), fn ($v) => $v !== null);
        $cls = [
            'green' => 'bg-emerald-100 text-emerald-950 ring-emerald-300 hover:bg-emerald-200',
            'yellow' => 'bg-amber-100 text-amber-950 ring-amber-300 hover:bg-amber-200',
            'red' => 'bg-red-100 text-red-900 ring-red-300 hover:bg-red-200',
            'closed' => 'bg-chrome-100 text-chrome-500 ring-chrome-200 hover:bg-chrome-200',
            'past' => 'bg-white text-chrome-500 ring-chrome-200 hover:bg-chrome-50',
        ];
        $dot = ['green' => 'bg-emerald-600', 'yellow' => 'bg-amber-500', 'red' => 'bg-red-600', 'closed' => 'bg-chrome-300', 'past' => 'bg-transparent'];
        $statusText = ['green' => 'libre', 'yellow' => 'pocas horas', 'red' => 'completo', 'closed' => 'cerrado o sin horario', 'past' => 'pasado'];
        $dateKey = $day->format('Y-m-d');
    @endphp

    <div class="py-6">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-5">
            @if ($errors->has('booking'))
                <div class="rounded-lg bg-vinyl-50 p-3.5 text-sm text-vinyl-800 ring-1 ring-vinyl-200" role="alert">{{ $errors->first('booking') }}</div>
            @endif

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.agenda.index', $q(['fecha' => $prev])) }}" class="bp-btn-ghost inline-flex min-h-[44px] min-w-[44px] items-center justify-center !px-3 !py-1.5" aria-label="Mes anterior">←</a>
                <a href="{{ route('admin.agenda.index', $q(['fecha' => $today])) }}" class="bp-btn-ghost inline-flex min-h-[44px] items-center !px-3 !py-1.5 !text-xs">Hoy</a>
                <a href="{{ route('admin.agenda.index', $q(['fecha' => $next])) }}" class="bp-btn-ghost inline-flex min-h-[44px] min-w-[44px] items-center justify-center !px-3 !py-1.5" aria-label="Mes siguiente">→</a>
                <p class="font-semibold first-letter:uppercase">{{ $day->translatedFormat('F Y') }}</p>
            </div>

            @if ($isOwner && $members->count() > 1)
                <form method="GET" action="{{ route('admin.agenda.index') }}" class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="fecha" value="{{ $dateKey }}">
                    <label for="barbero">Barbero:</label>
                    <select id="barbero" name="barbero" class="bp-input min-h-[44px] !py-1">
                        <option value="">Todos</option>
                        @foreach ($members as $m)<option value="{{ $m->id }}" @selected($staffFilter === $m->id)>{{ $m->name }}</option>@endforeach
                    </select>
                    <button class="bp-btn-ghost min-h-[44px] !px-3 !py-1.5 !text-xs">Filtrar</button>
                </form>
            @endif

            <section class="bp-panel p-3 sm:p-4" aria-label="Calendario del mes">
                <div class="grid grid-cols-7 gap-1 text-center text-xs font-semibold text-chrome-500" aria-hidden="true">
                    @foreach (['L', 'M', 'X', 'J', 'V', 'S', 'D'] as $w)<span>{{ $w }}</span>@endforeach
                </div>
                <div class="bp-cal-grid mt-1 grid grid-cols-7 gap-1">
                    @foreach ($cells as $c)
                        @if ($c === null)
                            <span class="min-h-[56px]"></span>
                        @else
                            <a href="{{ route('admin.agenda.index', array_filter(['fecha' => $c['date'], 'barbero' => $filterParam])) }}#dia"
                               style="--d: {{ min($loop->index, 30) * 10 }}ms" data-day="{{ $c['date'] }}" data-status="{{ $c['status'] }}" data-count="{{ $c['count'] }}"
                               @if ($c['selected']) data-selected="1" aria-current="date" @endif
                               aria-label="{{ \Carbon\CarbonImmutable::parse($c['date'])->translatedFormat('l j \d\e F') }}, {{ $c['count'] }} cita(s), {{ $statusText[$c['status']] }}"
                               @class(['flex min-h-[56px] flex-col items-center justify-center rounded-lg px-1 py-1.5 text-sm font-semibold ring-1 focus-visible:outline focus-visible:outline-2 focus-visible:outline-pedal', $cls[$c['status']], 'outline outline-2 outline-pedal' => $c['today'], '!ring-2 !ring-pedal shadow-md' => $c['selected']])>
                                <span>{{ $c['day'] }}</span>
                                <span class="flex items-center gap-1 text-[11px] font-medium tabular-nums">
                                    <span class="h-1.5 w-1.5 rounded-full {{ $dot[$c['status']] }}" aria-hidden="true"></span>{{ $c['count'] }}
                                </span>
                            </a>
                        @endif
                    @endforeach
                </div>
                <ul class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-chrome-700" aria-label="Leyenda">
                    <li class="flex items-center gap-1.5"><span class="h-3 w-3 rounded-full bg-emerald-600"></span> Libre</li>
                    <li class="flex items-center gap-1.5"><span class="h-3 w-3 rounded-full bg-amber-500"></span> Pocas horas</li>
                    <li class="flex items-center gap-1.5"><span class="h-3 w-3 rounded-full bg-red-600"></span> Completo</li>
                    <li class="flex items-center gap-1.5"><span class="h-3 w-3 rounded-full bg-chrome-300"></span> Cerrado / sin horario</li>
                    <li class="text-chrome-500">El número es el de citas del día.</li>
                </ul>
            </section>
            <p class="text-sm text-chrome-500">{{ $monthTotal }} cita(s) este mes.</p>

            {{-- Día seleccionado --}}
            <h3 id="dia" class="bp-slide scroll-mt-4 text-lg font-semibold first-letter:uppercase">{{ ucfirst($day->translatedFormat('l j \d\e F')) }}</h3>
            @forelse ($visible as $m)
                @php
                    $g = $grid[$m->id] ?? ['closed' => true, 'rows' => []];
                    $mine = $byStaff->get($m->id, collect());
                    $cancelled = $mine->where('status', 'cancelled');
                @endphp
                <section class="bp-panel bp-slide" aria-label="Horas de {{ $m->name }}">
                    <h4 class="border-b border-chrome-100 px-4 py-2 text-sm font-semibold">{{ $m->name }} <span class="font-normal text-chrome-500">· {{ $mine->where('status', '!=', 'cancelled')->count() }} cita(s)</span></h4>
                    @if ($g['closed'])
                        <p class="bg-chrome-50 px-4 py-3 text-sm text-chrome-500">Cerrado (sin horario este día).</p>
                    @endif
                    @if ($g['rows'] !== [])
                        <ul class="divide-y divide-chrome-100">
                            @foreach ($g['rows'] as $row)
                                @if ($row['type'] === 'booking')
                                    @include('admin.booking._booking', ['b' => $row['booking'], 'showStaff' => false, 'canForce' => $canForce])
                                @elseif ($row['type'] === 'busy')
                                    <li class="flex min-h-[32px] items-center gap-3 border-l-4 border-amber-300 bg-amber-50/60 px-4 py-1 text-xs text-amber-900" data-slot="busy">
                                        <span class="w-12 font-semibold tabular-nums">{{ $row['time'] }}</span> ocupado
                                    </li>
                                @elseif ($row['type'] === 'off')
                                    <li class="flex min-h-[44px] items-center gap-3 border-l-4 border-chrome-300 bg-chrome-100 px-4 py-1 text-sm text-chrome-500" data-slot="off">
                                        <span class="w-12 font-semibold tabular-nums">{{ $row['time'] }}</span> Descanso / Ausencia @if ($row['note'])<span class="text-xs">· {{ $row['note'] }}</span>@endif
                                    </li>
                                @else
                                    <li @class(['flex min-h-[44px] items-center justify-between gap-3 border-l-4 px-4 py-1 text-sm', 'border-emerald-500 bg-emerald-50 text-emerald-900' => ! $row['past'], 'border-chrome-200 bg-white text-chrome-400' => $row['past']]) data-slot="free" @if ($row['past']) data-past="1" @endif>
                                        <span class="flex items-center gap-3"><span class="w-12 font-semibold tabular-nums">{{ $row['time'] }}</span> <span @class(['font-semibold', 'text-emerald-700' => ! $row['past']])>Libre</span></span>
                                        @unless ($row['past'])
                                            <a href="{{ route('admin.agenda.index', array_filter(['fecha' => $dateKey, 'hora' => $row['time'], 'con' => $isOwner ? $m->id : null, 'barbero' => $filterParam])) }}#nueva"
                                               class="inline-flex min-h-[44px] items-center rounded-lg px-3 text-xs font-semibold text-emerald-800 underline">+ Reservar aquí</a>
                                        @endunless
                                    </li>
                                @endif
                            @endforeach
                        </ul>
                    @endif
                    @if ($cancelled->isNotEmpty())
                        <details class="border-t border-chrome-100">
                            <summary class="flex min-h-[44px] cursor-pointer items-center px-4 text-xs font-semibold text-chrome-500">Canceladas ({{ $cancelled->count() }})</summary>
                            <ul class="divide-y divide-chrome-100">@foreach ($cancelled as $b)@include('admin.booking._booking', ['b' => $b, 'showStaff' => false, 'canForce' => $canForce])@endforeach</ul>
                        </details>
                    @endif
                </section>
            @empty
                <p class="text-sm text-chrome-500">No hay nadie en la agenda.</p>
            @endforelse

            {{-- Cita manual --}}
            <details id="nueva" class="bp-panel scroll-mt-4 p-5" @if (($errors->any() && ! $errors->has('stamp')) || $prefill !== []) open @endif>
                <summary class="cursor-pointer font-semibold">+ Nueva cita manual</summary>
                <form method="POST" action="{{ route('admin.agenda.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2"
                      x-data="agendaForm(@js(['slotsUrl' => route('admin.agenda.slots', [], false), 'date' => $day->format('Y-m-d'), 'old' => (object) (old() ?: $prefill)]))">
                    @csrf
                    <div>
                        <x-input-label for="m_service" value="Servicio" />
                        <select id="m_service" name="service_id" x-model="serviceId" required class="bp-input mt-1 block w-full">
                            <option value="">Elige…</option>
                            @foreach ($services as $s)<option value="{{ $s->id }}">{{ $s->name }} ({{ $s->duration_minutes }} min)</option>@endforeach
                        </select>
                        <x-input-error :messages="$errors->get('service_id')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="m_staff" value="Barbero" />
                        @if (Auth::user()->isOwner())
                            <select id="m_staff" name="staff_id" x-model="staffId" class="bp-input mt-1 block w-full">
                                <option value="">Cualquiera</option>
                                @foreach ($bookableMembers as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach
                            </select>
                        @else
                            <p class="mt-2 text-sm">{{ Auth::user()->name }} (tú)</p>
                        @endif
                        <x-input-error :messages="$errors->get('staff_id')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="m_date" value="Día" />
                        <input id="m_date" type="date" name="date" x-model="date" required class="bp-input mt-1 block w-full">
                        <x-input-error :messages="$errors->get('date')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="m_time" value="Hora" />
                        <template x-if="!force">
                            <select id="m_time" name="time" x-model="time" required class="bp-input mt-1 block w-full">
                                <option value="" x-text="loading ? 'Buscando…' : (times.length ? 'Elige hora…' : 'Sin huecos ese día')"></option>
                                <template x-for="t in times" :key="t"><option :value="t" x-text="t" :selected="t === time"></option></template>
                            </select>
                        </template>
                        <template x-if="force">
                            <input id="m_time" type="time" name="time" x-model="time" step="300" required class="bp-input mt-1 block w-full">
                        </template>
                        <x-input-error :messages="$errors->get('time')" class="mt-1" />
                        @if ($canForce)
                            <label class="mt-2 flex items-center gap-2 text-xs"><input type="checkbox" name="force" value="1" x-model="force" class="rounded border-chrome-300"> Forzar hora (fuera de horario; nunca solapa otra cita)</label>
                        @endif
                    </div>
                    <div>
                        <x-input-label for="m_name" value="Cliente" />
                        <x-text-input id="m_name" name="name" maxlength="60" class="mt-1 block w-full" :value="old('name')" required />
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="m_phone" value="Teléfono (opcional)" />
                        <x-text-input id="m_phone" name="phone" inputmode="numeric" maxlength="9" class="mt-1 block w-full" :value="old('phone')" />
                        <x-input-error :messages="$errors->get('phone')" class="mt-1" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-input-label for="m_notes" value="Notas (opcional)" />
                        <x-text-input id="m_notes" name="notes" maxlength="500" class="mt-1 block w-full" :value="old('notes')" />
                    </div>
                    <div class="sm:col-span-2"><x-primary-button>Crear cita</x-primary-button></div>
                </form>
            </details>
        </div>
    </div>
</x-app-layout>
