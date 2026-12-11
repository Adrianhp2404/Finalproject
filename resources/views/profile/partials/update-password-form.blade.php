<section>
    <header>
        <h2 class="text-lg font-medium text-pedal">
            {{ __('Update Password') }}
        </h2>

        <p class="mt-1 text-sm text-chrome-600">
            {{ __('Ensure your account is using a long, random password to stay secure.') }}
        </p>
    </header>

    <form method="post" action="{{ route('password.update') }}" class="mt-6 space-y-6">
        @csrf
        @method('put')

        <div>
            <x-input-label for="update_password_current_password" :value="__('Current Password')" />
            <x-text-input id="update_password_current_password" name="current_password" type="password" class="mt-1 block w-full" autocomplete="current-password" />
            <x-input-error :messages="$errors->updatePassword->get('current_password')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="update_password_password" :value="__('New Password')" />
            <x-text-input id="update_password_password" name="password" type="password" class="mt-1 block w-full" autocomplete="new-password" minlength="10" maxlength="72" required />
            <x-input-error :messages="$errors->updatePassword->get('password')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="update_password_password_confirmation" :value="__('Confirm Password')" />
            <x-text-input id="update_password_password_confirmation" name="password_confirmation" type="password" class="mt-1 block w-full" autocomplete="new-password" minlength="10" maxlength="72" required />
            <x-input-error :messages="$errors->updatePassword->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save') }}</x-primary-button>

            @if (session('status') === 'password-updated')
                <p
                    x-data="{ show: true }"
                    x-show="show"
                    x-transition
                    x-init="setTimeout(() => show = false, 2000)"
                    class="text-sm text-chrome-600"
                >{{ __('Saved.') }}</p>
            @endif
        </div>
    </form>
</section>

<section class="mt-10 border-t border-chrome-100 pt-6">
    <header>
        <h2 class="text-lg font-medium text-pedal">Cerrar sesión en los demás dispositivos</h2>
        <p class="mt-1 text-sm text-chrome-600">Si perdiste el móvil o entraste desde un ordenador ajeno: se cerrará la sesión (y la app instalada) en todos los dispositivos menos en este.</p>
    </header>
    <form method="post" action="{{ route('profile.logout-others') }}" class="mt-4 space-y-4">
        @csrf
        <div>
            <x-input-label for="logout_others_password" value="Tu contraseña" />
            <x-text-input id="logout_others_password" name="password" type="password" class="mt-1 block w-full" autocomplete="current-password" required />
            <x-input-error :messages="$errors->logoutOthers->get('password')" class="mt-2" />
        </div>
        <x-primary-button>Cerrar las demás sesiones</x-primary-button>
    </form>
</section>
