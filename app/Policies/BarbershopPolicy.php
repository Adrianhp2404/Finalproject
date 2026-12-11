<?php

namespace App\Policies;

use App\Models\Barbershop;
use App\Models\User;

class BarbershopPolicy
{
    public function view(User $user, Barbershop $shop): bool
    {
        return $user->worksAt($shop->id);
    }

    /** Marca, promos y equipo: solo el dueño. */
    public function update(User $user, Barbershop $shop): bool
    {
        return $user->worksAt($shop->id) && $user->isOwner();
    }
}
