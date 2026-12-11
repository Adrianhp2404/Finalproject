<?php

namespace App\Services\Stamps;

use App\Models\LoyaltyPass;
use App\Models\Transaction;

final class StampResult
{
    public function __construct(
        public readonly LoyaltyPass $pass,
        public readonly Transaction $transaction,
        public readonly bool $replayed = false,
        public readonly bool $completed = false,
    ) {}

    public function toArray(): array
    {
        $pass = $this->pass;

        return [
            'status' => 'stamped',
            'replayed' => $this->replayed,
            'completed' => $pass->isComplete(),
            'just_completed' => $this->completed,
            'customer' => $pass->customer->name,
            'stamps' => $pass->stamps,
            'required' => $pass->barbershop->stamps_required,
            'reward' => $pass->barbershop->reward_text,
            'type' => $this->transaction->type,
            'delta' => $this->transaction->delta,
        ];
    }
}
