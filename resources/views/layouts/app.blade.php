<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#4A0F1A">

        <title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name', 'BarberPass') }}</title>

        @if (request()->is('admin', 'admin/*') && auth()->user()?->barbershop)
            {{-- App del barbero: solo en el panel, nunca en las páginas de clientes --}}
            <link rel="manifest" href="{{ route('admin.app.manifest', auth()->user()->barbershop) }}">
            <link rel="apple-touch-icon" href="{{ route('brand.icon', ['barbershop' => auth()->user()->barbershop, 'size' => 180, 'v' => auth()->user()->barbershop->updated_at?->timestamp]) }}">
            <meta name="apple-mobile-web-app-capable" content="yes">
            <meta name="apple-mobile-web-app-title" content="Sellar">
            <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
            <meta name="mobile-web-app-capable" content="yes">
        @endif
        @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/admin.js'])
    </head>
    <body @class(["bg-floor font-sans text-pedal antialiased", "bp-panel-app" => request()->is("admin", "admin/*")])>
        <div class="min-h-screen">
            @include('layouts.navigation')

            @isset($header)
                <header class="border-b border-black/[.06] bg-white/70">
                    <div class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8 [&_h2]:font-display [&_h2]:text-[1.9rem] [&_h2]:font-extrabold [&_h2]:uppercase [&_h2]:leading-none [&_h2]:tracking-wide [&_h2]:text-pedal">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <main class="pb-16">
                @foreach ([
                    ['status', 'bg-emerald-50 text-emerald-900 ring-emerald-200', 'status', 'check'],
                    ['warning', 'bg-amber-50 text-amber-950 ring-amber-200', 'alert', 'bell'],
                ] as [$key, $classes, $role, $icon])
                    @if (session($key))
                        <div class="mx-auto mt-5 max-w-7xl px-4 sm:px-6 lg:px-8">
                            <div class="bp-flash flex items-start gap-3 rounded-lg p-3.5 text-sm ring-1 {{ $classes }}" role="{{ $role }}">
                                <x-icon :name="$icon" class="h-5 w-5 shrink-0" />{{ session($key) }}
                            </div>
                        </div>
                    @endif
                @endforeach
                @if ($errors->has('session'))
                    <div class="mx-auto mt-5 max-w-7xl px-4 sm:px-6 lg:px-8">
                        <div class="bp-flash rounded-lg bg-amber-50 p-3.5 text-sm text-amber-900 ring-1 ring-amber-200" role="alert">{{ $errors->first('session') }}</div>
                    </div>
                @endif
                @if ($errors->has('stamp'))
                    <div class="mx-auto mt-5 max-w-7xl px-4 sm:px-6 lg:px-8">
                        <div class="bp-flash rounded-lg bg-vinyl-50 p-3.5 text-sm text-vinyl-800 ring-1 ring-vinyl-200" role="alert">{{ $errors->first('stamp') }}</div>
                    </div>
                @endif
                {{ $slot }}
            </main>
            @if (request()->is('admin', 'admin/*'))
                @include('layouts.partials.app-tabbar')
            @endif
        </div>
    </body>
</html>
