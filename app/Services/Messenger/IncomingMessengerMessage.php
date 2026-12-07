<?php

namespace App\Services\Messenger;

use Illuminate\Support\Carbon;

readonly class IncomingMessengerMessage
{
    public function __construct(
        public string $senderId,
        public ?string $recipientId,
        public string $messageId,
        public string $text,
        public int $timestamp,
        public string $eventIsoTimestamp,
    ) {}

    /**
     * Parses a single Messenger `messaging` entry if it represents an inbound text message.
     *
     * @param  array<string, mixed>  $event
     */
    public static function fromEvent(array $event): ?self
    {
        $message = $event['message'] ?? null;

        if (! is_array($message) || ! empty($message['is_echo'])) {
            return null;
        }

        $senderId = isset($event['sender']['id']) && is_scalar($event['sender']['id'])
            ? trim((string) $event['sender']['id'])
            : '';

        $messageId = isset($message['mid']) && is_scalar($message['mid'])
            ? trim((string) $message['mid'])
            : '';

        $text = isset($message['text']) && is_string($message['text'])
            ? trim($message['text'])
            : '';

        if ($senderId === '' || $messageId === '' || $text === '') {
            return null;
        }

        $recipientId = isset($event['recipient']['id']) && is_scalar($event['recipient']['id'])
            ? trim((string) $event['recipient']['id'])
            : null;

        if ($recipientId === '') {
            $recipientId = null;
        }

        $rawTimestamp = isset($event['timestamp']) && is_numeric($event['timestamp'])
            ? (int) $event['timestamp']
            : now()->getTimestampMs();

        $eventAt = $rawTimestamp > 9_999_999_999
            ? Carbon::createFromTimestampMsUTC($rawTimestamp)
            : Carbon::createFromTimestampUTC($rawTimestamp);

        return new self(
            senderId: $senderId,
            recipientId: $recipientId,
            messageId: $messageId,
            text: $text,
            timestamp: $rawTimestamp,
            eventIsoTimestamp: $eventAt->toIso8601String(),
        );
    }

    public function eventAt(): Carbon
    {
        return Carbon::parse($this->eventIsoTimestamp)->utc();
    }
}
