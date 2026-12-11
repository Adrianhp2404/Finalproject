<?php

namespace App\Policies;

use App\Models\LoyaltyPass;
use App\Models\User;

class LoyaltyPassPolicy
{
    /** Sumar/quitar sellos y canjear: cualquier miembro del personal de esa barbería. */
    public function stamp(User $user, LoyaltyPass $pass): bool
    {
        return $user->worksAt($pass->barbershop_id);
    }

    public function message(User $user, LoyaltyPass $pass): bool
    {
        return $user->worksAt($pass->barbershop_id) && $user->isOwner();
    }
}
