<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

class BookingPolicy
{
    /** El dueño gestiona todas las citas de su barbería; un barbero solo las suyas. Nunca entre barberías. */
    public function manage(User $user, Booking $booking): bool
    {
        return $user->worksAt($booking->barbershop_id)
            && ($user->isOwner() || $booking->staff_id === $user->id);
    }
}
