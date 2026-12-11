<?php

namespace App\Console\Commands;

use App\Models\Barbershop;
use App\Models\User;
use App\Support\Invitations;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateShop extends Command
{
    protected $signature = 'barberpass:create-shop {slug : Identificador en la URL (/b/{slug})} {name : Nombre comercial} {email : Email del dueño}';

    protected $description = 'Crea una barbería y su dueño, y muestra el enlace de acceso al panel';

    public function handle(): int
    {
        $data = [
            'slug' => Str::lower((string) $this->argument('slug')),
            'name' => (string) $this->argument('name'),
            'email' => Str::lower((string) $this->argument('email')),
        ];

        $validator = Validator::make($data, [
            'slug' => ['required', 'alpha_dash:ascii', 'min:3', 'max:60', 'unique:barbershops,slug'],
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        [$shop, $user] = DB::transaction(function () use ($data) {
            $shop = Barbershop::create(['slug' => $data['slug'], 'name' => $data['name']]);
            $user = new User(['name' => $data['name'], 'email' => $data['email']]);
            $user->barbershop_id = $shop->id;
            $user->role = User::ROLE_OWNER;
            Invitations::prepare($user);
            $user->save();

            return [$shop, $user];
        });

        $this->info("Barbería «{$shop->name}» creada.");
        $this->table(['Dato', 'Valor'], [
            ['URL de captación (QR)', route('onboarding.show', $shop)],
            ['Panel', route('login')],
            ['Usuario', $user->email],
        ]);
        $this->line('Enlace de acceso para el dueño (elige su contraseña, válido '.Invitations::DAYS.' días):');
        $this->line(Invitations::url($user));

        return self::SUCCESS;
    }
}
