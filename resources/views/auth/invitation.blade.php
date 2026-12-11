<x-guest-layout>
    <h1 class="text-lg font-semibold text-pedal">Hola, {{ $user->name }}</h1>
    <p class="mt-1 text-sm text-chrome-600">
        Elige tu contraseña para entrar al panel de <strong>{{ $user->barbershop?->name ?? config('app.name') }}</strong>.
        Después entrarás siempre con <strong>{{ $user->email }}</strong>.
    </p>

    <form method="POST" action="{{ $action }}" class="mt-6 space-y-4">
        @csrf
        <div>
            <x-input-label for="password" value="Contraseña (mín. 10 caracteres, letras y números)" />
            <x-text-input id="password" class="block mt-1 w-full" type="password" name="password" required autofocus autocomplete="new-password" minlength="10" maxlength="72" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="password_confirmation" value="Repite la contraseña" />
            <x-text-input id="password_confirmation" class="block mt-1 w-full" type="password" name="password_confirmation" required autocomplete="new-password" minlength="10" maxlength="72" />
        </div>
        <x-primary-button class="w-full justify-center">Guardar y entrar</x-primary-button>
    </form>
</x-guest-layout>
