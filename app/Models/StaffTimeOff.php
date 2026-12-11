<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ausencia puntual (vacaciones, descanso…) en UTC. */
class StaffTimeOff extends Model
{
    protected $table = 'staff_time_off';

    protected $fillable = ['barbershop_id', 'user_id', 'starts_at', 'ends_at', 'note'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }
}
