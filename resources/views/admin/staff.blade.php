<x-app-layout>
    <x-slot name="title">Equipo</x-slot>
    <x-slot name="header">
        <h2>Equipo</h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @if ($errors->has('team'))
                <div class="rounded-lg bg-vinyl-50 p-3.5 text-sm text-vinyl-800 ring-1 ring-vinyl-200" role="alert">{{ $errors->first('team') }}</div>
            @endif

            <div class="grid gap-3 sm:grid-cols-2 text-sm">
                <div class="bp-panel p-4">
                    <p class="font-semibold">Dueño</p>
                    <p class="mt-1 text-chrome-600">Todo lo del barbero y además: diseño de la tarjeta, promociones, equipo (invitar, cambiar roles, eliminar), eliminar clientes y métricas.</p>
                </div>
                <div class="bp-panel p-4">
                    <p class="font-semibold">Barbero</p>
                    <p class="mt-1 text-chrome-600">Escáner, sellar y canjear, ver clientes y su historial.</p>
                </div>
            </div>

            <ul class="divide-y divide-chrome-100 bp-panel ">
                @foreach ($users as $u)
                    @php($me = $u->is(Auth::user()))
                    @php($lastOwner = $u->isOwner() && $ownerCount <= 1)
                    <li class="p-4 text-sm">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-medium">{{ $u->name }}
                                    <span class="ml-1 rounded px-1.5 py-0.5 text-xs {{ $u->isOwner() ? 'bg-vinyl-50 text-vinyl-800' : 'bg-floor' }}">{{ $u->isOwner() ? 'Dueño' : 'Barbero' }}</span>
                                    @if ($me)<span class="ml-1 text-xs text-chrome-500">(tú)</span>@endif
                                </p>
                                <p class="text-chrome-500 break-all">{{ $u->email }}</p>
                            </div>

                            @unless ($u->isPlatformAdmin())
                                <div class="flex items-center gap-3">
                                    @if ($lastOwner)
                                        <span class="text-xs text-chrome-500">Único dueño</span>
                                    @else
                                        <form method="POST" action="{{ route('admin.staff.role', $u) }}"
                                              data-confirm="{{ $u->isOwner() ? ($me ? '¿Pasar a ser barbero? Dejarás de poder gestionar el diseño y el equipo.' : "¿Pasar a {$u->name} a barbero?") : "¿Hacer dueño a {$u->name}? Podrá cambiar el diseño, gestionar el equipo y eliminar clientes." }}">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="role" value="{{ $u->isOwner() ? 'barber' : 'owner' }}">
                                            <button class="text-xs font-semibold underline">{{ $u->isOwner() ? 'Pasar a barbero' : 'Hacer dueño' }}</button>
                                        </form>
                                        @unless ($me)
                                            <form method="POST" action="{{ route('admin.staff.destroy', $u) }}" data-confirm="¿Eliminar a {{ $u->name }} del equipo? Ya no podrá entrar al panel.">
                                                @csrf @method('DELETE')
                                                <button class="text-xs text-red-700 underline">Eliminar</button>
                                            </form>
                                        @endunless
                                    @endif
                                </div>
                            @endunless
                        </div>

                        @if ($u->hasPendingInvitation())
                            <div class="mt-2 flex flex-wrap gap-2">
                                <input readonly value="{{ \App\Support\Invitations::url($u) }}" class="min-w-0 flex-1 rounded-md border-chrome-300 bg-chrome-50 text-xs" data-copy-source>
                                <button type="button" data-copy class="rounded-md bg-vinyl-600 hover:bg-vinyl-700 px-3 py-1 text-xs font-semibold text-white">Copiar enlace</button>
                                <a href="{{ \App\Support\Invitations::mailto($u, $shop->name) }}" class="rounded-md px-3 py-1 text-xs ring-1 ring-chrome-300">Email</a>
                            </div>
                        @elseif (! $me && ! $u->isPlatformAdmin())
                            <form method="POST" action="{{ route('admin.staff.reinvite', $u) }}" class="mt-1" data-confirm="Se anulará su contraseña y se generará un enlace nuevo.">@csrf<button class="text-xs underline">Nuevo enlace de acceso</button></form>
                        @endif
                    </li>
                @endforeach
            </ul>

            <form method="POST" action="{{ route('admin.staff.store') }}" class="bp-panel p-5  space-y-4">
                @csrf
                <h3 class="bp-h">Añadir al equipo</h3>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="name" value="Nombre" />
                        <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name')" required maxlength="80" autocomplete="name" pattern="[\p{L}\p{M}][\p{L}\p{M}\s'’.\-]*" title="Solo letras, espacios, apóstrofos y guiones" />
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="email" value="Email" />
                        <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email')" required maxlength="254" inputmode="email" autocomplete="off" autocapitalize="none" />
                        <x-input-error :messages="$errors->get('email')" class="mt-1" />
                    </div>
                </div>
                <fieldset>
                    <legend class="text-sm font-medium">Rol</legend>
                    <div class="mt-2 grid grid-cols-2 gap-2 text-sm">
                        <label class="flex items-center gap-2 rounded-lg p-3 ring-1 ring-chrome-300 has-[:checked]:ring-2 has-[:checked]:ring-vinyl-600">
                            <input type="radio" name="role" value="barber" @checked(old('role', 'barber') === 'barber')> Barbero
                        </label>
                        <label class="flex items-center gap-2 rounded-lg p-3 ring-1 ring-chrome-300 has-[:checked]:ring-2 has-[:checked]:ring-vinyl-600">
                            <input type="radio" name="role" value="owner" @checked(old('role') === 'owner')> Dueño
                        </label>
                    </div>
                    <x-input-error :messages="$errors->get('role')" class="mt-1" />
                </fieldset>
                <p class="text-xs text-chrome-500">Se genera un enlace de acceso (caduca en {{ \App\Support\Invitations::DAYS }} días y vale una sola vez) para que elija su contraseña. Puedes añadir tantos dueños y barberos como quieras.</p>
                <x-primary-button>Añadir</x-primary-button>
            </form>
        </div>
    </div>
</x-app-layout>
