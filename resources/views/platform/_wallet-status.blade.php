<div class="grid gap-4 md:grid-cols-3">
    <div @class(['rounded-xl p-4 shadow-sm ring-1', 'bg-emerald-50 ring-emerald-200' => $appleReady, 'bg-white ring-chrome-200' => ! $appleReady])>
        <p class="text-sm font-semibold"> Apple Wallet</p>
        <p class="mt-1 text-sm {{ $appleReady ? 'text-emerald-800' : 'text-chrome-600' }}">{{ $appleReady ? 'Activo para todas las barberías' : 'Sin configurar: los clientes de iPhone usan la tarjeta web' }}</p>
    </div>
    <div @class(['rounded-xl p-4 shadow-sm ring-1', 'bg-emerald-50 ring-emerald-200' => $googleReady, 'bg-white ring-chrome-200' => ! $googleReady])>
        <p class="text-sm font-semibold">Google Wallet</p>
        <p class="mt-1 text-sm {{ $googleReady ? 'text-emerald-800' : 'text-chrome-600' }}">{{ $googleReady ? 'Activo para todas las barberías' : 'Sin configurar: los clientes de Android usan la tarjeta web' }}</p>
    </div>
    <div @class(['rounded-xl p-4 shadow-sm ring-1', 'bg-emerald-50 ring-emerald-200' => $publicUrl['ok'], 'bg-amber-50 ring-amber-200' => ! $publicUrl['ok']])>
        <p class="text-sm font-semibold">Dirección pública</p>
        <p class="mt-1 break-all text-sm {{ $publicUrl['ok'] ? 'text-emerald-800' : 'text-amber-900' }}">{{ $publicUrl['url'] }}</p>
        @unless ($publicUrl['ok'])
            <p class="mt-1 text-xs text-amber-900">{{ $publicUrl['reason'] }} Para que las Wallets y los móviles de los clientes funcionen, publica la web en un dominio con HTTPS (ver README → Despliegue).</p>
        @endunless
    </div>
</div>
