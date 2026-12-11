<x-app-layout>
    <x-slot name="title">Servicios</x-slot>
    <x-slot name="header"><h2>Servicios</h2></x-slot>

    <div class="py-6">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @include('admin.booking._nav', ['active' => 'services'])
            @if ($errors->has('service'))
                <div class="rounded-lg bg-vinyl-50 p-3.5 text-sm text-vinyl-800 ring-1 ring-vinyl-200" role="alert">{{ $errors->first('service') }}</div>
            @endif

            <ul class="bp-panel divide-y divide-chrome-100">
                @forelse ($services as $s)
                    <li class="p-4">
                        <form method="POST" action="{{ route('admin.booking.services.update', $s) }}" class="grid gap-3 sm:grid-cols-6">
                            @csrf @method('PUT')
                            <div class="sm:col-span-4"><x-input-label value="Nombre" /><x-text-input name="name" maxlength="80" class="mt-1 block w-full" :value="$s->name" required /></div>
                            <div class="sm:col-span-2"><x-input-label value="Duración (min)" /><x-text-input name="duration_minutes" type="number" min="5" max="480" step="5" class="mt-1 block w-full" :value="$s->duration_minutes" required /></div>
                            <div class="sm:col-span-6"><x-input-label value="Descripción (opcional)" /><x-text-input name="description" maxlength="200" class="mt-1 block w-full" :value="$s->description" /></div>
                            <div class="sm:col-span-2"><x-input-label value="Precio € (opcional)" /><x-text-input name="price" inputmode="decimal" class="mt-1 block w-full" :value="$s->price_cents === null ? '' : number_format($s->price_cents / 100, 2, ',', '')" /></div>
                            <div class="sm:col-span-2"><x-input-label value="Orden" /><x-text-input name="sort_order" type="number" min="0" max="9999" class="mt-1 block w-full" :value="$s->sort_order" /></div>
                            <label class="flex items-end gap-2 pb-2 text-sm sm:col-span-2"><input type="checkbox" name="active" value="1" @checked($s->active) class="rounded border-chrome-300 text-vinyl-700 focus:ring-vinyl-500"> Activo</label>
                            <div class="sm:col-span-6 flex items-center gap-3"><x-primary-button>Guardar</x-primary-button></div>
                        </form>
                        <form method="POST" action="{{ route('admin.booking.services.destroy', $s) }}" data-confirm="¿Eliminar este servicio?" class="mt-2">
                            @csrf @method('DELETE')<button class="text-sm text-vinyl-700 underline">Eliminar servicio</button>
                        </form>
                    </li>
                @empty
                    <li class="p-4 text-sm text-chrome-500">Todavía no hay servicios. Añade el primero abajo.</li>
                @endforelse
            </ul>

            <form method="POST" action="{{ route('admin.booking.services.store') }}" class="bp-panel grid gap-3 p-5 sm:grid-cols-6">
                @csrf
                <h3 class="bp-h sm:col-span-6">Nuevo servicio</h3>
                <div class="sm:col-span-4"><x-input-label for="n_name" value="Nombre" /><x-text-input id="n_name" name="name" maxlength="80" class="mt-1 block w-full" :value="old('name')" required /><x-input-error :messages="$errors->get('name')" class="mt-1" /></div>
                <div class="sm:col-span-2"><x-input-label for="n_dur" value="Duración (min)" /><x-text-input id="n_dur" name="duration_minutes" type="number" min="5" max="480" step="5" class="mt-1 block w-full" :value="old('duration_minutes', 30)" required /><x-input-error :messages="$errors->get('duration_minutes')" class="mt-1" /></div>
                <div class="sm:col-span-6"><x-input-label for="n_desc" value="Descripción (opcional)" /><x-text-input id="n_desc" name="description" maxlength="200" class="mt-1 block w-full" :value="old('description')" /><x-input-error :messages="$errors->get('description')" class="mt-1" /></div>
                <div class="sm:col-span-2"><x-input-label for="n_price" value="Precio € (opcional)" /><x-text-input id="n_price" name="price" inputmode="decimal" class="mt-1 block w-full" :value="old('price')" /><x-input-error :messages="$errors->get('price')" class="mt-1" /></div>
                <div class="sm:col-span-2"><x-input-label for="n_order" value="Orden" /><x-text-input id="n_order" name="sort_order" type="number" min="0" max="9999" class="mt-1 block w-full" :value="old('sort_order', 0)" /></div>
                <label class="flex items-end gap-2 pb-2 text-sm sm:col-span-2"><input type="checkbox" name="active" value="1" checked class="rounded border-chrome-300 text-vinyl-700 focus:ring-vinyl-500"> Activo</label>
                <div class="sm:col-span-6"><x-primary-button>Añadir servicio</x-primary-button></div>
            </form>
        </div>
    </div>
</x-app-layout>
