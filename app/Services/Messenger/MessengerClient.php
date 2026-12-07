<?php

namespace App\Services\Messenger;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class MessengerClient
{
    /**
     * Sends a plain-text reply to a Messenger user via the Facebook Graph Send API.
     */
    public function sendText(string $recipientPsid, string $text): MessengerSendResult
    {
        $pageAccessToken = trim((string) config('services.messenger.page_access_token', ''));

        if ($pageAccessToken === '') {
            Log::error('Messenger Send API aborted: page access token is not configured.', [
                'recipient_id' => $recipientPsid,
            ]);

            return new MessengerSendResult(
                sent: false,
                recipientId: $recipientPsid,
                error: 'Messenger page access token is not configured.',
            );
        }

        $trimmedText = trim($text);

        if ($trimmedText === '') {
            Log::warning('Messenger Send API aborted: reply text is empty.', [
                'recipient_id' => $recipientPsid,
            ]);

            return new MessengerSendResult(
                sent: false,
                recipientId: $recipientPsid,
                error: 'Messenger reply text cannot be empty.',
            );
        }

        $graphUrl = rtrim((string) config('services.messenger.graph_api_url', 'https://graph.facebook.com'), '/');
        $graphVersion = trim((string) config('services.messenger.graph_api_version', 'v21.0'), '/');
        $timeout = max(1, (int) config('services.messenger.timeout', 10));
        $maxLength = max(100, (int) config('services.messenger.max_reply_length', 1800));

        $endpoint = "{$graphUrl}/{$graphVersion}/me/messages";
        $sanitizedText = Str::limit($trimmedText, $maxLength, '...');
        $startedAt = hrtime(true);

        try {
            $response = Http::withToken($pageAccessToken)
                ->acceptJson()
                ->asJson()
                ->timeout($timeout)
                ->post($endpoint, [
                    'messaging_type' => 'RESPONSE',
                    'recipient' => ['id' => $recipientPsid],
                    'message' => ['text' => $sanitizedText],
                ]);

            $latencyMs = $this->elapsedMs($startedAt);

            if ($response->successful()) {
                $replyMessageId = $response->json('message_id');

                return new MessengerSendResult(
                    sent: true,
                    recipientId: $recipientPsid,
                    replyMessageId: is_scalar($replyMessageId) ? (string) $replyMessageId : null,
                    latencyMs: $latencyMs,
                    statusCode: $response->status(),
                );
            }

            $graphError = $response->json('error.message');
            $graphErrorCode = $response->json('error.code');
            $errorDetail = is_string($graphError) && $graphError !== ''
                ? $graphError
                : 'Graph API returned HTTP '.$response->status();

            Log::error('Messenger Send API returned an error response.', [
                'recipient_id' => $recipientPsid,
                'status' => $response->status(),
                'graph_error_code' => is_scalar($graphErrorCode) ? $graphErrorCode : null,
                'error' => $errorDetail,
                'messenger_ms' => $latencyMs,
            ]);

            return new MessengerSendResult(
                sent: false,
                recipientId: $recipientPsid,
                latencyMs: $latencyMs,
                statusCode: $response->status(),
                error: 'Messenger Send API error: '.$errorDetail,
            );
        } catch (ConnectionException $exception) {
            $latencyMs = $this->elapsedMs($startedAt);

            Log::error('Messenger Send API connection or timeout error.', [
                'recipient_id' => $recipientPsid,
                'error' => $exception->getMessage(),
                'messenger_ms' => $latencyMs,
            ]);

            return new MessengerSendResult(
                sent: false,
                recipientId: $recipientPsid,
                latencyMs: $latencyMs,
                error: 'Messenger Send API timeout/connection error: '.$exception->getMessage(),
            );
        } catch (Throwable $exception) {
            $latencyMs = $this->elapsedMs($startedAt);

            Log::error('Messenger Send API unexpected error.', [
                'recipient_id' => $recipientPsid,
                'error' => $exception->getMessage(),
                'messenger_ms' => $latencyMs,
            ]);

            return new MessengerSendResult(
                sent: false,
                recipientId: $recipientPsid,
                latencyMs: $latencyMs,
                error: 'Messenger Send API unexpected error: '.$exception->getMessage(),
            );
        }
    }

    private function elapsedMs(int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
