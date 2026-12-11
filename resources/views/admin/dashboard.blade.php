<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2>Panel · {{ $shop->name }}</h2>
            <a href="{{ route('admin.scanner') }}" class="bp-btn"><x-icon name="scan" class="h-5 w-5" /> Abrir escáner</a>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <x-install-app title="Instala la app para sellar" text="Ábrela desde la pantalla de inicio y sella al momento, sin iniciar sesión cada vez." />

            @if (! $walletReady && auth()->user()->isOwner())
                <div class="rounded-xl bg-sky-50 p-4 text-sm text-sky-900 ring-1 ring-sky-200" role="status">
                    <strong>Apple/Google Wallet aún no está activado.</strong> Tus clientes ya pueden usar la tarjeta web y el QR,
                    pero no verán el botón «Añadir a Wallet» hasta que el administrador de la plataforma lo configure.
                </div>
            @endif

            @if ($shop->hasCustomerLimit())
                @php $usage = $customerCount / $shop->max_customers; @endphp
                <div @class([
                    'rounded-xl p-4 text-sm ring-1',
                    'bg-red-50 text-red-900 ring-red-200' => $usage >= 1,
                    'bg-amber-50 text-amber-900 ring-amber-200' => $usage >= 0.9 && $usage < 1,
                    'bg-white text-chrome-700 ring-chrome-200' => $usage < 0.9,
                ]) role="status">
                    <strong>Clientes: {{ $customerCount }} / {{ $shop->max_customers }}.</strong>
                    @if ($usage >= 1)
                        Has llegado al máximo de tu plan: no se pueden crear tarjetas nuevas. Los clientes que ya tienen tarjeta siguen funcionando con normalidad. Habla con el administrador de la plataforma para ampliarlo.
                    @elseif ($usage >= 0.9)
                        Estás cerca del máximo de tu plan. Habla con el administrador de la plataforma si necesitas ampliarlo.
                    @endif
                </div>
            @endif

            @if ($completed->isNotEmpty())
                <div class="rounded-xl bg-amber-50 p-4 ring-1 ring-amber-200">
                    <p class="font-semibold text-amber-900">{{ $completed->count() }} tarjeta(s) completa(s) pendientes de canjear</p>
                    <ul class="mt-2 flex flex-wrap gap-2">
                        @foreach ($completed as $p)
                            <li><a href="{{ route('admin.customers.show', $p->customer_id) }}" class="inline-block rounded-full bg-white px-3 py-1 text-sm ring-1 ring-amber-300 hover:bg-amber-100">{{ $p->customer->name }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                @foreach ([
                    ['Tarjetas', $metrics['cards'], $metrics['active90'].' activas (90 días)'],
                    ['Sellos esta semana', $metrics['stampsWeek'], 'incluye bonus de referidos'],
                    ['Premios canjeados', $metrics['redeemed'], $metrics['redeemedMonth'].' este mes'],
                    ['Clientes recurrentes', $metrics['recurring'], '≥ 2 visitas en días distintos'],
                ] as [$label, $value, $hint])
                    <div class="bp-panel p-4 ">
                        <p class="text-sm text-chrome-500">{{ $label }}</p>
                        <p class="mt-1 font-display text-4xl font-extrabold tabular-nums">{{ number_format($value, 0, ',', '.') }}</p>
                        <p class="mt-1 text-xs text-chrome-400">{{ $hint }}</p>
                    </div>
                @endforeach
            </div>

            <div class="bp-panel p-4 ">
                <p class="font-display text-lg font-extrabold uppercase tracking-wide text-pedal">Sellos por día · últimos 30 días</p>
                @php $max = max(1, $chart->max('count')); @endphp
                <svg viewBox="0 0 300 100" class="mt-3 h-40 w-full" preserveAspectRatio="none" role="img" aria-label="Gráfico de sellos por día">
                    @foreach ($chart as $i => $day)
                        @php $h = $day['count'] / $max * 90; @endphp
                        <rect x="{{ $i * 10 + 1 }}" y="{{ 95 - $h }}" width="8" height="{{ max($h, 0.5) }}" rx="1.5" class="fill-vinyl-500">
                            <title>{{ $day['date']->isoFormat('ddd D MMM') }}: {{ $day['count'] }}</title>
                        </rect>
                    @endforeach
                    <line x1="0" y1="95.5" x2="300" y2="95.5" class="stroke-chrome-200" stroke-width="0.5"/>
                </svg>
                <div class="mt-1 flex justify-between text-xs text-chrome-400">
                    <span>{{ $chart->first()['date']->isoFormat('D MMM') }}</span><span>máx. {{ $max }}/día</span><span>hoy</span>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                <div class="bp-panel p-4 ">
                    <p class="font-display text-lg font-extrabold uppercase tracking-wide text-pedal">Últimos movimientos</p>
                    <ul class="mt-3 divide-y divide-chrome-100 text-sm">
                        @forelse ($recent as $t)
                            <li class="flex items-center justify-between py-2">
                                <a href="{{ route('admin.customers.show', $t->pass->customer_id) }}" class="font-medium hover:underline">{{ $t->pass->customer->name }}</a>
                                <span class="text-chrome-500">{{ $t->label() }} ({{ $t->delta > 0 ? '+' : '' }}{{ $t->delta }}) · {{ $t->created_at->diffForHumans() }}</span>
                            </li>
                        @empty
                            <li class="py-2 text-chrome-500">Aún no hay movimientos.</li>
                        @endforelse
                    </ul>
                </div>

                <div class="bp-panel p-4 ">
                    <p class="font-display text-lg font-extrabold uppercase tracking-wide text-pedal">Captación</p>
                    <p class="mt-2 text-sm text-chrome-600">Imprime este QR y ponlo en el mostrador: el cliente lo escanea para crear su tarjeta o ver la suya.</p>
                    <div class="mt-3 flex items-center gap-4">
                        <canvas data-qr="{{ route('onboarding.show', $shop) }}" class="!h-40 !w-40 shrink-0"></canvas>
                        <div><code class="break-all text-xs text-chrome-500">{{ route('onboarding.show', $shop) }}</code><br><button type="button" data-qr-download="{{ route('onboarding.show', $shop) }}" data-qr-filename="qr-{{ $shop->slug }}.png" class="bp-btn-ghost mt-3 !px-3 !py-1.5 !text-xs"><x-icon name="arrow" class="h-4 w-4 rotate-90" /> Descargar QR para imprimir</button></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
