<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function view(User $user, Customer $customer): bool
    {
        return $user->worksAt($customer->barbershop_id);
    }

    public function update(User $user, Customer $customer): bool
    {
        return $user->worksAt($customer->barbershop_id);
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $user->worksAt($customer->barbershop_id) && $user->isOwner();
    }
}
