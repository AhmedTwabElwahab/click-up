<?php

namespace App\Shared\Support;

use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Facades\Log;

class SafeBroadcast
{
    public static function dispatch(object $event): void
    {
        try {
            event($event);
        } catch (BroadcastException $exception) {
            Log::warning('Real-time broadcast failed; transport unavailable.', [
                'event' => $event::class,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
