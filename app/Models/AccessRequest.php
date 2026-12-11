<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccessRequest extends Model
{
    protected $fillable = ['name', 'shop_name', 'city', 'contact', 'message'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    public function isEmail(): bool
    {
        return (bool) filter_var($this->contact, FILTER_VALIDATE_EMAIL);
    }
}
