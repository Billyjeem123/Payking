<?php
namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ServerEventOccurred
{
    use Dispatchable, SerializesModels;

    public string $eventName;
    public string $message;
    public array $context;

    public function __construct(string $eventName, string $message, array $context = [])
    {
        $this->eventName = $eventName;
        $this->message = $message;
        $this->context = $context;
    }
}
