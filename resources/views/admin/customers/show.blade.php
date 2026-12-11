<x-app-layout>
    <x-slot name="title">{{ $customer->name }}</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2>{{ $customer->name }}</h2>
            <a href="{{ route('admin.customers.index') }}" class="text-sm underline">← Clientes</a>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 grid gap-6 lg:grid-cols-[22rem_1fr]">
            <div class="space-y-4">
                <x-loyalty-card :shop="$shop" :pass="$pass" />

                @if ($pass->isComplete())
                    <div class="rounded-xl bg-amber-50 p-3 text-sm font-medium text-amber-900 ring-1 ring-amber-200">Tarjeta completa: {{ $shop->reward_text }}</div>
                @endif

                <div class="grid grid-cols-3 gap-2">
                    @foreach ([['admin.passes.add', '+1 sello', 'bg-emerald-600'], ['admin.passes.remove', '−1 sello', 'bg-vinyl-700'], ['admin.passes.redeem', 'Canjear', 'bg-amber-600']] as [$route, $label, $color])
                        <form method="POST" action="{{ route($route, $pass) }}" @if ($route === 'admin.passes.redeem') data-confirm="¿Canjear el premio y reiniciar la tarjeta?" @endif>
                            @csrf
                            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            <button @disabled($route === 'admin.passes.redeem' && ! $pass->isComplete())
                                    class="w-full rounded-lg {{ $color }} px-3 py-2 text-sm font-semibold text-white disabled:opacity-40">{{ $label }}</button>
                        </form>
                    @endforeach
                </div>

                <dl class="rounded-xl bg-white p-4 text-sm shadow-sm space-y-1">
                    <div class="flex justify-between"><dt class="text-chrome-500">Contacto</dt><dd>{{ $customer->phone ?? $customer->email }}</dd></div>
                    <div class="flex justify-between"><dt class="text-chrome-500">Alta</dt><dd>{{ $customer->created_at->format('d/m/Y') }}</dd></div>
                    <div class="flex justify-between"><dt class="text-chrome-500">Sellos totales</dt><dd>{{ $pass->total_stamps }}</dd></div>
                    <div class="flex justify-between"><dt class="text-chrome-500">Premios canjeados</dt><dd>{{ $pass->rewards_redeemed }}</dd></div>
                    <div class="flex justify-between"><dt class="text-chrome-500">Código referido</dt><dd class="font-mono">{{ $pass->referral_code }}</dd></div>
                    <div class="flex justify-between"><dt class="text-chrome-500">Amigos invitados</dt><dd>{{ $referrals }}</dd></div>
                    @if ($pass->pending_referral_stamps > 0)
                        <div class="flex justify-between"><dt class="text-chrome-500">Sellos de invitación pendientes</dt><dd class="font-semibold text-amber-700">{{ $pass->pending_referral_stamps }} <span class="font-normal text-chrome-500">(al canjear)</span></dd></div>
                    @endif
                    @if ($pass->referrer)
                        <div class="flex justify-between"><dt class="text-chrome-500">Invitado por</dt><dd>{{ $pass->referrer->customer->name }}</dd></div>
                    @endif
                    <div class="flex justify-between"><dt class="text-chrome-500">Wallet Apple</dt><dd>{{ $pass->appleDevices()->count() }} disp.</dd></div>
                </dl>

                <details class="rounded-xl bg-white p-4 text-sm shadow-sm">
                    <summary class="cursor-pointer font-semibold">Vincular a otro móvil / nueva contraseña</summary>
                    <p class="mt-2 text-chrome-600">Que el cliente escanee este QR con su móvil (válido 15 min y una sola vez): se le abre su tarjeta y puede elegir una contraseña nueva. Úsalo si cambió de teléfono, olvidó la contraseña o su tarjeta es de antes y no tiene.</p>
                    <canvas data-qr="{{ $claimUrl }}" class="mx-auto mt-3 h-48 w-48"></canvas>
                </details>

                @if (Auth::user()->isOwner())
                    <a href="{{ route('admin.promos.create', ['cliente' => $customer->id]) }}" class="block rounded-xl bg-white p-4 text-sm font-semibold shadow-sm hover:bg-chrome-50">✉️ Enviar mensaje a su Wallet</a>
                @endif
            </div>

            <div class="bp-panel p-4 ">
                <p class="font-semibold">Historial</p>
                <ul class="mt-3 divide-y divide-chrome-100 text-sm">
                    @forelse ($transactions as $t)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <div>
                                <span class="font-medium">{{ $t->label() }}</span>
                                <span @class(['ml-1 font-mono', 'text-emerald-700' => $t->delta > 0, 'text-red-700' => $t->delta < 0])>{{ $t->delta > 0 ? '+' : '' }}{{ $t->delta }}</span>
                                <span class="text-chrome-500">· {{ $t->methodLabel() }}@if ($t->staff) · {{ $t->staff->name }}@endif</span>
                                @if ($t->note)<p class="text-xs text-chrome-500">{{ $t->note }}</p>@endif
                            </div>
                            <time class="text-chrome-500" datetime="{{ $t->created_at->toIso8601String() }}">{{ $t->created_at->format('d/m/Y H:i') }}</time>
                        </li>
                    @empty
                        <li class="py-2 text-chrome-500">Sin movimientos todavía.</li>
                    @endforelse
                </ul>
                <div class="mt-3">{{ $transactions->links() }}</div>
            </div>

            @can('delete', $customer)
                <div class="bp-panel p-4 ring-1 ring-red-200">
                    <p class="font-semibold text-red-800">Eliminar cliente</p>
                    <p class="mt-1 text-sm text-chrome-600">Borra para siempre a {{ $customer->name }}, su tarjeta, sus sellos y su historial (derecho de supresión). Si la tenía en Google Wallet, queda marcada como caducada. No se puede deshacer.</p>
                    <form method="POST" action="{{ route('admin.customers.destroy', $customer) }}" class="mt-3"
                          data-confirm="¿Eliminar definitivamente a «{{ $customer->name }}» y su tarjeta? No se puede deshacer.">
                        @csrf @method('DELETE')
                        <x-danger-button>Eliminar cliente</x-danger-button>
                    </form>
                </div>
            @endcan
        </div>
    </div>
</x-app-layout>
