<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Franja semanal de un miembro del equipo. weekday ISO (1 = lunes … 7 = domingo), horas locales «HH:MM». */
class StaffSchedule extends Model
{
    protected $fillable = ['barbershop_id', 'user_id', 'weekday', 'start_time', 'end_time'];

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }
}
