<?php

namespace App\Services\Messenger;

use Illuminate\Support\Facades\DB;

class MessengerIdempotency
{
    /**
     * Atomically claims a Messenger `message.mid` so it is only accepted once.
     */
    public function claim(IncomingMessengerMessage $message): bool
    {
        $now = now();

        $inserted = DB::table('messenger_processed_messages')->insertOrIgnore([
            'message_id' => $message->messageId,
            'sender_id' => $message->senderId,
            'recipient_id' => $message->recipientId,
            'status' => 'processing',
            'event_timestamp' => $message->eventAt(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $inserted === 1;
    }

    /**
     * Atomically transitions a claimed message from `processing` to `running`
     * so duplicate job invocations (or repeated terminate cycles) never execute twice.
     */
    public function acquireExecution(string $messageId): bool
    {
        $updated = DB::table('messenger_processed_messages')
            ->where('message_id', $messageId)
            ->where('status', 'processing')
            ->update([
                'status' => 'running',
                'updated_at' => now(),
            ]);

        return $updated === 1;
    }

    /**
     * Marks a previously claimed Messenger message with its final processing status.
     */
    public function markProcessed(string $messageId, string $status, ?string $reportId = null): void
    {
        DB::table('messenger_processed_messages')
            ->where('message_id', $messageId)
            ->update([
                'status' => $status,
                'report_id' => $reportId,
                'processed_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
