<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#561120">
        <title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name', 'BarberPass') }}</title>
        {{ $head ?? '' }}
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-pedal antialiased">
        <div class="bp-upholstery on-vinyl flex min-h-dvh flex-col items-center justify-center px-4 py-10">
            <a href="{{ route('home') }}" aria-label="BarberPass, inicio"><x-wordmark /></a>
            <div class="bp-stitch mt-8 w-full max-w-md rounded-[1.4rem] p-2.5">
                <div class="rounded-2xl bg-white px-6 py-7 text-pedal shadow-[0_24px_60px_-24px_rgba(0,0,0,.6)] sm:px-8">
                    @if ($errors->has('session'))
                        <div class="mb-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900" role="alert">{{ $errors->first('session') }}</div>
                    @endif
                    {{ $slot }}
                </div>
            </div>
            <a href="{{ route('home') }}" class="mt-8 text-sm text-vinyl-100 underline decoration-dashed underline-offset-4 hover:text-white">Volver a la portada</a>
        </div>
    </body>
</html>
