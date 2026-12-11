<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AppleDevice extends Model
{
    protected $fillable = ['device_id', 'push_token'];

    protected $hidden = ['push_token'];

    public function passes(): BelongsToMany
    {
        return $this->belongsToMany(LoyaltyPass::class, 'apple_registrations', 'apple_device_id', 'pass_id')
            ->withTimestamps();
    }
}
