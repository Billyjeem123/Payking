<?php

namespace App\Listeners;

use App\Events\KoraPayAccountCreation;
use App\Events\UserVerifiedForNomba;
use App\Helpers\KycLogger;
use App\Services\KoraPayService;
use App\Services\NombaService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class CreateKoraPayVirtualAccount
{
    /**
     * Create the event listener.
     */
    protected $korapayService;

    public function __construct(KoraPayService $korapayService)
    {
        $this->korapayService = $korapayService;
    }

    /**
     * Handle the event.
     */
    public function handle(KoraPayAccountCreation $event): void
    {
        try {
             $this->korapayService->createVirtualAccount($event->validatedData, $event->user);
            KycLogger::log("Kora Pay virtual account created successfully for User: {$event->user->id}");

        } catch (\Exception $e) {
            KycLogger::error("Event Listener Error: Failed to create Korapay account", [
                'user_id' => $event->user->id,
                'error' => $e->getMessage()
            ]);

            throw $e;
        }
    }
}
