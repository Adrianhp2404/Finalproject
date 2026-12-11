<x-app-layout>
    <x-slot name="title">Escáner</x-slot>
    <x-slot name="header">
        <h2>Escáner de sellos</h2>
    </x-slot>

    <div class="py-4" id="scanner-app"
         data-scan-url="{{ route('admin.scan') }}">
        <div class="max-w-xl mx-auto px-4 space-y-4">

            {{-- Cámara --}}
            <div class="relative overflow-hidden rounded-2xl bg-black shadow">
                <video data-scanner-video class="aspect-square w-full object-cover" playsinline muted></video>
                <div id="scanner-fallback" class="hidden aspect-square w-full"></div>
                <div class="pointer-events-none absolute inset-10 rounded-2xl border-4 border-white/70"></div>
                <div data-scanner-idle class="absolute inset-0 grid place-items-center bg-black/70">
                    <button type="button" data-scanner-start class="rounded-xl bg-white px-5 py-3 font-semibold">Activar cámara</button>
                </div>
            </div>
            <p data-scanner-hint class="text-center text-sm text-chrome-500">Apunta al QR de la tarjeta del cliente (Wallet o web).</p>

            <x-install-app title="Instala la app para sellar" text="Se abre directamente en el escáner, sin volver a iniciar sesión." />

            {{-- Resultado --}}
            <div data-scanner-result class="hidden rounded-2xl p-4 shadow ring-1" role="status" aria-live="polite">
                <div class="flex items-center gap-3">
                    <span data-result-icon class="bp-badge hidden" aria-hidden="true"></span>
                    <p data-result-title class="text-lg font-semibold"></p>
                </div>
                <p data-result-body class="mt-1 text-sm"></p>
                <div data-result-actions class="mt-3 flex flex-wrap gap-2"></div>
            </div>

        </div>
    </div>
</x-app-layout>
