<?php


namespace App\Events;

use App\Models\User;
use Illuminate\Queue\SerializesModels;
use Illuminate\Foundation\Events\Dispatchable;

class QuidaxAddressRequested
{
    use Dispatchable, SerializesModels;

    public User $user;
    public string $currency;

    public function __construct(User $user, string $currency)
    {
        $this->user = $user;
        $this->currency = $currency;
    }
}
