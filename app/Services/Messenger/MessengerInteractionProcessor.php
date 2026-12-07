<?php

namespace App\Services\Messenger;

use App\Services\Muse\MuseClient;
use App\Services\Muse\MuseResponse;
use App\Services\Reports\ReportApiClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class MessengerInteractionProcessor
{
    public function __construct(
        private readonly MessengerIdempotency $idempotency,
        private readonly MuseClient $museClient,
        private readonly MessengerClient $messengerClient,
        private readonly ReportApiClient $reportApiClient,
    ) {}

    /**
     * Executes the end-to-end Messenger -> MUSE -> Messenger Send API -> POST /api/reportes flow.
     *
     * @return array<string, mixed>|null Normalized report payload, or null when skipped as duplicate.
     */
    public function process(IncomingMessengerMessage $message, bool $alreadyClaimed = false): ?array
    {
        if (! $alreadyClaimed && ! $this->idempotency->claim($message)) {
            return null;
        }

        if (! $this->idempotency->acquireExecution($message->messageId)) {
            return null;
        }

        $startedAt = hrtime(true);

        $museResponse = $this->museClient->respond($message);
        $sendResult = $this->messengerClient->sendText($message->senderId, $museResponse->reply);

        $processedAt = now()->utc();
        $totalLatencyMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

        $reportPayload = $this->buildReportPayload(
            message: $message,
            museResponse: $museResponse,
            sendResult: $sendResult,
            processedAt: $processedAt,
            totalLatencyMs: $totalLatencyMs,
        );

        $persistResult = $this->reportApiClient->store($reportPayload);
        $messengerMeta = $reportPayload['messenger'];
        $finalStatus = (string) $messengerMeta['status'];

        $logContext = [
            'message_id' => $message->messageId,
            'sender_id' => $message->senderId,
            'status' => $finalStatus,
            'escalated' => (bool) $messengerMeta['escalated'],
            'escalation_reason' => $messengerMeta['escalation_reason'],
            'muse_ms' => $messengerMeta['muse_ms'],
            'messenger_ms' => $messengerMeta['messenger_ms'],
            'total_latency_ms' => $totalLatencyMs,
            'report_stored' => $persistResult->stored,
            'report_id' => $persistResult->reportId,
            'error' => $messengerMeta['error'],
        ];

        if (! $persistResult->stored) {
            Log::warning('Messenger interaction processed, but report persistence failed.', [
                ...$logContext,
                'persist_status_code' => $persistResult->statusCode,
                'persist_error' => $persistResult->error,
            ]);
        } elseif (in_array($finalStatus, ['muse_error', 'delivery_error', 'failed'], true)) {
            Log::error('Messenger interaction completed with errors.', $logContext);
        } else {
            Log::info('Messenger interaction processed and persisted.', $logContext);
        }

        $this->idempotency->markProcessed(
            messageId: $message->messageId,
            status: $finalStatus,
            reportId: $persistResult->reportId,
        );

        return $reportPayload;
    }

    /**
     * Builds the report payload aligned with `ReportNormalizer` and `POST /api/reportes`.
     *
     * @return array<string, mixed>
     */
    private function buildReportPayload(
        IncomingMessengerMessage $message,
        MuseResponse $museResponse,
        MessengerSendResult $sendResult,
        Carbon $processedAt,
        int $totalLatencyMs,
    ): array {
        $museFailed = $museResponse->status === 'muse_error';
        $deliveryFailed = ! $sendResult->sent;

        $finalStatus = match (true) {
            $museFailed && $deliveryFailed => 'failed',
            $deliveryFailed => 'delivery_error',
            $museFailed => 'muse_error',
            $museResponse->escalated => 'escalated',
            default => 'answered',
        };

        $escalated = $museResponse->escalated || $deliveryFailed;
        $escalationReason = $museResponse->escalationReason
            ?? ($deliveryFailed ? 'messenger_delivery_failed' : null);

        $errors = array_values(array_filter([
            $museResponse->error,
            $sendResult->error,
        ]));
        $combinedError = $errors === [] ? null : implode(' | ', $errors);

        $note = match ($finalStatus) {
            'answered' => $museResponse->reply,
            'escalated' => 'Escalamiento a humano'.($escalationReason ? " ({$escalationReason})" : '').': '.$museResponse->reply,
            default => 'Incidencia en integración Messenger/MUSE: '.($combinedError ?? 'Error no especificado.'),
        };

        return [
            'request_id' => 'messenger:'.$message->messageId,
            'canal' => 'messenger',
            'tipo' => 'messenger_interaction',
            'fecha_reporte' => $processedAt->format('Y-m-d'),
            'mes' => ucfirst($processedAt->copy()->locale('es')->translatedFormat('F Y')),
            'titular' => 'Messenger · '.$message->senderId,
            'periodo' => 'Messenger · '.$processedAt->format('Y-m-d H:i:s').' UTC',
            'moneda' => 'MXN',
            'updated_at' => $processedAt->toIso8601String(),
            'nota' => $note,
            'messenger' => [
                'channel' => 'messenger',
                'sender_id' => $message->senderId,
                'recipient_id' => $message->recipientId,
                'message_id' => $message->messageId,
                'incoming_message' => $message->text,
                'reply_message' => $museResponse->reply,
                'reply_message_id' => $sendResult->replyMessageId,
                'status' => $finalStatus,
                'escalated' => $escalated,
                'escalation_reason' => $escalationReason,
                'guardrail_flags' => $museResponse->guardrailFlags,
                'muse_status' => $museResponse->status,
                'muse_ms' => $museResponse->latencyMs,
                'muse_latency_ms' => $museResponse->latencyMs,
                'delivery_status' => $sendResult->sent ? 'sent' : 'failed',
                'messenger_ms' => $sendResult->latencyMs,
                'delivery_latency_ms' => $sendResult->latencyMs,
                'total_latency_ms' => $totalLatencyMs,
                'error' => $combinedError,
                'event_timestamp' => $message->eventIsoTimestamp,
                'processed_at' => $processedAt->toIso8601String(),
            ],
        ];
    }
}
