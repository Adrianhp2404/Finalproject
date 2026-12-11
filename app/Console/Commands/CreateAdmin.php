<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Invitations;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'barberpass:create-admin {email : Email del administrador} {--name=Administrador : Nombre}';

    protected $description = 'Crea un administrador de la plataforma (panel de empresa) y muestra su enlace de acceso';

    public function handle(): int
    {
        $email = Str::lower((string) $this->argument('email'));
        $validator = Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $user = User::firstOrNew(['email' => $email]);
        $user->name = $user->exists ? $user->name : (string) $this->option('name');
        $user->is_platform_admin = true;
        if (! $user->exists || $user->hasPendingInvitation()) {
            Invitations::prepare($user);
        }
        $user->save();

        $this->info("Administrador de la plataforma: {$user->email}");
        if ($user->hasPendingInvitation()) {
            $this->line('Abre este enlace para elegir tu contraseña (válido '.Invitations::DAYS.' días):');
            $this->line(Invitations::url($user));
        } else {
            $this->line('Ya tenía contraseña: entra en '.route('login'));
        }

        return self::SUCCESS;
    }
}
