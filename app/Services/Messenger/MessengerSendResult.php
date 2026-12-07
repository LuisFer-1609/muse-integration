<?php

namespace App\Services\Messenger;

readonly class MessengerSendResult
{
    public function __construct(
        public bool $sent,
        public string $recipientId,
        public ?string $replyMessageId = null,
        public int $latencyMs = 0,
        public ?int $statusCode = null,
        public ?string $error = null,
    ) {}
}
