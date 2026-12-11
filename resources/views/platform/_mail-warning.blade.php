@unless (app(\App\Services\MailConfigurator::class)->isConfigured())
    <div class="rounded-md border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900" role="alert">
        <strong>Los correos (recuperar contraseña) no se envían hasta configurar el SMTP.</strong>
        @unless (request()->routeIs('platform.mail.*'))
            <a href="{{ route('platform.mail.edit') }}" class="underline">Configurar el correo</a>
        @endunless
    </div>
@endunless
