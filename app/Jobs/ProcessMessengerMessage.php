<?php

namespace App\Jobs;

use App\Services\Messenger\IncomingMessengerMessage;
use App\Services\Messenger\MessengerInteractionProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessMessengerMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly IncomingMessengerMessage $message,
    ) {}

    public function handle(MessengerInteractionProcessor $processor): void
    {
        $processor->process($this->message, alreadyClaimed: true);
    }
}
