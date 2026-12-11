<x-public-layout title="Wallet no disponible">
    <div class="mt-10 rounded-2xl bg-white p-6 text-center shadow">
        
        <h1 class="mt-3 text-lg font-semibold">Wallet no disponible todavía</h1>
        <p class="mt-2 text-sm text-chrome-600">{{ $message }}</p>
        <a href="{{ url()->previous() }}" class="mt-4 inline-block text-sm underline">Volver a la tarjeta web</a>
    </div>
</x-public-layout>
