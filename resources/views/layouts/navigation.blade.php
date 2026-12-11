<nav x-data="{ open: false }" data-top-nav class="on-vinyl relative bg-vinyl-800 text-vinyl-100 shadow-[0_1px_0_rgba(0,0,0,.3)]">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="flex h-16 items-center justify-between gap-4">
            <div class="flex min-w-0 items-center gap-8">
                <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3">
                    <x-wordmark size="sm" />
                    @if (Auth::user()->barbershop)
                        <span class="hidden truncate text-sm font-semibold text-white lg:inline max-w-[12rem]">{{ Auth::user()->barbershop->name }}</span>
                    @endif
                </a>
                <div class="hidden h-16 items-stretch gap-1 md:flex" data-nav-desktop>
                    @include('layouts.partials.nav-links', ['component' => 'nav-link'])
                </div>
            </div>

            <div class="hidden md:flex md:items-center" data-nav-desktop>
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-vinyl-100 transition hover:bg-white/10 hover:text-white">
                            <span class="grid h-7 w-7 place-items-center rounded-full bg-chrome-200 text-xs font-bold text-pedal">{{ mb_strtoupper(mb_substr(Auth::user()->name, 0, 1)) }}</span>
                            <span class="max-w-[9rem] truncate">{{ Auth::user()->name }}</span>
                            <svg class="h-4 w-4 opacity-70" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.3 7.3a1 1 0 011.4 0L10 10.6l3.3-3.3a1 1 0 111.4 1.4l-4 4a1 1 0 01-1.4 0l-4-4a1 1 0 010-1.4z" clip-rule="evenodd" /></svg>
                        </button>
                    </x-slot>
                    <x-slot name="content">
                        <div class="border-b border-chrome-100 px-4 py-2 text-xs text-chrome-500">{{ Auth::user()->email }}</div>
                        <x-dropdown-link :href="route('profile.edit')">Perfil y contraseña</x-dropdown-link>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="block w-full px-4 py-2 text-start text-sm text-pedal hover:bg-chrome-50 focus:bg-chrome-50 focus:outline-none">Cerrar sesión</button>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <button @click="open = ! open" :aria-expanded="open" aria-label="Menú" data-nav-burger class="grid h-10 w-10 place-items-center rounded-md text-vinyl-100 hover:bg-white/10 md:hidden">
                <x-icon name="menu" x-show="! open" />
                <x-icon name="close" x-show="open" x-cloak />
            </button>
        </div>
    </div>
    <div aria-hidden="true" class="bp-stitch-x opacity-60"></div>

    <div x-show="open" x-cloak class="border-t border-black/20 bg-vinyl-900 md:hidden">
        <div class="space-y-1 px-2 py-3">
            @include('layouts.partials.nav-links', ['component' => 'responsive-nav-link'])
        </div>
        <div class="border-t border-white/10 px-4 py-3">
            <p class="font-semibold text-white">{{ Auth::user()->name }}</p>
            <p class="text-sm text-vinyl-200">{{ Auth::user()->email }}</p>
            <div class="mt-3 flex gap-2">
                <a href="{{ route('profile.edit') }}" class="rounded-md px-3 py-2 text-sm ring-1 ring-white/20">Perfil</a>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="rounded-md px-3 py-2 text-sm ring-1 ring-white/20">Cerrar sesión</button></form>
            </div>
        </div>
    </div>
</nav>
