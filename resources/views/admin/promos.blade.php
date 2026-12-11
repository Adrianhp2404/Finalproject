<x-app-layout>
    <x-slot name="title">Promos</x-slot>
    <x-slot name="header">
        <h2>Mensajes y promociones</h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('admin.promos.store') }}" class="bp-panel p-5  space-y-4"
                  x-data="{ target: '{{ old('target', $preselected ? 'customer' : 'all') }}', body: @js(old('body', '')) }">
                @csrf
                <p class="text-sm text-chrome-600">
                    El mensaje se muestra en la tarjeta y dispara una notificación en la pantalla de bloqueo (Apple y Google Wallet), sin app.
                    Google limita a 3 notificaciones por tarjeta cada 24 h: úsalo con moderación.
                </p>
                <fieldset class="flex gap-4 text-sm">
                    <label class="flex items-center gap-2"><input type="radio" name="target" value="all" x-model="target"> Todos los clientes</label>
                    <label class="flex items-center gap-2"><input type="radio" name="target" value="customer" x-model="target"> Un cliente</label>
                </fieldset>
                <div x-show="target === 'customer'" x-cloak>
                    <x-input-label for="customer_id" value="Cliente" />
                    <select id="customer_id" name="customer_id" class="mt-1 block w-full rounded-lg border-chrome-300">
                        <option value="">— Elige —</option>
                        @foreach ($customers as $c)
                            <option value="{{ $c->id }}" @selected(old('customer_id', $preselected) == $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('customer_id')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="header" value="Título (opcional)" />
                    <input id="header" name="header" maxlength="60" value="{{ old('header') }}" placeholder="{{ $shop->name }}" class="mt-1 block w-full rounded-lg border-chrome-300">
                </div>
                <div>
                    <x-input-label for="body" value="Mensaje" />
                    <textarea id="body" name="body" rows="3" maxlength="200" required x-model="body" class="mt-1 block w-full rounded-lg border-chrome-300" placeholder="Este jueves 2x1 en arreglo de barba ✂️"></textarea>
                    <p class="text-right text-xs text-chrome-400"><span x-text="body.length"></span>/200</p>
                    <x-input-error :messages="$errors->get('body')" class="mt-1" />
                </div>
                <x-primary-button>Enviar</x-primary-button>
            </form>
        </div>
    </div>
</x-app-layout>
