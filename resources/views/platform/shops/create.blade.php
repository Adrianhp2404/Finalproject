<x-app-layout>
    <x-slot name="title">Nueva barbería</x-slot>
    <x-slot name="header">
        <h2>Nueva barbería</h2>
    </x-slot>

    <div class="py-6">
        <form method="POST" action="{{ route('platform.shops.store') }}" class="max-w-2xl mx-auto px-4 space-y-6">
            @csrf
            @if ($from)<input type="hidden" name="solicitud" value="{{ $from->id }}">@endif
            <section class="bp-panel p-5  space-y-4">
                <h3 class="bp-h">Negocio</h3>
                <div>
                    <x-input-label for="name" value="Nombre de la barbería" />
                    <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name', $from?->shop_name)" required maxlength="80" />
                    <x-input-error :messages="$errors->get('name')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="slug" value="Identificador en la web (opcional, se genera del nombre)" />
                    <div class="mt-1 flex items-center rounded-md border border-chrome-300 focus-within:ring-1 focus-within:ring-vinyl-500">
                        <span class="pl-3 text-sm text-chrome-500">{{ url('/b') }}/</span>
                        <input id="slug" name="slug" value="{{ old('slug') }}" maxlength="60" pattern="[a-z0-9_-]*" class="flex-1 border-0 text-sm focus:ring-0" placeholder="mi-barberia">
                    </div>
                    <x-input-error :messages="$errors->get('slug')" class="mt-1" />
                </div>
            </section>
            <section class="bp-panel p-5  space-y-4">
                <h3 class="bp-h">Dueño (recibirá el enlace de acceso)</h3>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="owner_name" value="Nombre" />
                        <x-text-input id="owner_name" name="owner_name" class="mt-1 block w-full" :value="old('owner_name', $from?->name)" required maxlength="80" />
                        <x-input-error :messages="$errors->get('owner_name')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="owner_email" value="Email" />
                        <x-text-input id="owner_email" name="owner_email" type="email" class="mt-1 block w-full" :value="old('owner_email', $from && $from->isEmail() ? $from->contact : null)" required maxlength="254" inputmode="email" autocapitalize="none" autocomplete="off" />
                        <x-input-error :messages="$errors->get('owner_email')" class="mt-1" />
                    </div>
                </div>
                <p class="text-xs text-chrome-500">No se crea ninguna contraseña: el dueño la elige al abrir su enlace de acceso (válido {{ \App\Support\Invitations::DAYS }} días). Desde su panel personaliza la tarjeta, gestiona clientes, sella, envía promociones y da de alta a sus barberos.</p>
            </section>
            <section class="bp-panel p-5 space-y-2">
                <x-input-label for="max_customers" value="Máximo de clientes" />
                <x-text-input id="max_customers" name="max_customers" type="number" min="0" max="1000000" step="1" inputmode="numeric" class="block w-40" :value="old('max_customers', 0)" />
                <p class="text-xs text-chrome-500">0 = sin límite. Podrás cambiarlo después en la ficha de la barbería.</p>
                <x-input-error :messages="$errors->get('max_customers')" class="mt-1" />
            </section>
            <x-primary-button>Crear barbería</x-primary-button>
        </form>
    </div>
</x-app-layout>
