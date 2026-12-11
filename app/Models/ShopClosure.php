<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cierre de toda la barbería (festivos, vacaciones): rango de fechas locales, ambos días incluidos. */
class ShopClosure extends Model
{
    protected $fillable = ['barbershop_id', 'starts_on', 'ends_on', 'note'];

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];
    }
}
