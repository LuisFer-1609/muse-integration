<?php

namespace App\Services\Muse;

use App\Services\Messenger\IncomingMessengerMessage;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class MuseClient
{
    public function __construct(
        private readonly MuseGuardrails $guardrails,
        private readonly ?Application $app = null,
        private readonly ?Kernel $kernel = null,
    ) {}

    /**
     * Generates a guarded MUSE response for an inbound Messenger message.
     *
     * @param  list<array{role: string, content: string}>  $history
     */
    public function respond(IncomingMessengerMessage $message, array $history = []): MuseResponse
    {
        $preDecision = $this->guardrails->evaluateIncoming($message->text);

        if ($preDecision !== null) {
            Log::info('MUSE incoming guardrail triggered human escalation.', [
                'message_id' => $message->messageId,
                'sender_id' => $message->senderId,
                'escalation_reason' => $preDecision->escalationReason,
                'guardrail_flags' => $preDecision->guardrailFlags,
            ]);

            return $preDecision;
        }

        $endpoint = trim((string) config('services.muse.endpoint', ''));

        if ($endpoint === '') {
            Log::error('MUSE request aborted: MUSE_API_URL is not configured.', [
                'message_id' => $message->messageId,
                'sender_id' => $message->senderId,
            ]);

            return new MuseResponse(
                reply: $this->guardrails->fallbackReply(),
                status: 'muse_error',
                escalated: true,
                escalationReason: 'muse_not_configured',
                guardrailFlags: ['muse_fallback_used'],
                latencyMs: 0,
                error: 'MUSE API endpoint is not configured.',
            );
        }

        $apiKey = trim((string) config('services.muse.api_key', ''));
        $model = (string) config('services.muse.model', 'muse-default');
        $timeout = max(1, (int) config('services.muse.timeout', 15));
        $systemPrompt = (string) config('services.muse.system_prompt', '');

        $requestBody = [
            'model' => $model,
            'channel' => 'messenger',
            'sender_id' => $message->senderId,
            'message_id' => $message->messageId,
            'message' => $message->text,
            'system_prompt' => $systemPrompt,
            'constraints' => [
                'no_fabricated_data' => true,
                'no_unverified_folios' => true,
                'escalate_when_uncertain' => true,
            ],
        ];

        if ($history !== []) {
            $requestBody['history'] = $history;
        }

        $startedAt = hrtime(true);

        if ($this->isLocalMuseEndpoint($endpoint)) {
            return $this->dispatchInternal($endpoint, $apiKey, $requestBody, $message, $startedAt);
        }

        try {
            $request = Http::acceptJson()
                ->asJson()
                ->timeout($timeout);

            if ($apiKey !== '') {
                $request = $request->withToken($apiKey);
            }

            $response = $request->post($endpoint, $requestBody);

            $latencyMs = $this->elapsedMs($startedAt);

            if (! $response->successful()) {
                Log::error('MUSE API returned a non-success HTTP status.', [
                    'message_id' => $message->messageId,
                    'sender_id' => $message->senderId,
                    'status' => $response->status(),
                    'muse_ms' => $latencyMs,
                ]);

                return new MuseResponse(
                    reply: $this->guardrails->fallbackReply(),
                    status: 'muse_error',
                    escalated: true,
                    escalationReason: 'muse_http_error',
                    guardrailFlags: ['muse_fallback_used'],
                    latencyMs: $latencyMs,
                    error: 'MUSE returned HTTP '.$response->status(),
                );
            }

            $payload = $response->json();

            return $this->finalizePayload($payload, $message, $latencyMs, $response->status());
        } catch (ConnectionException $exception) {
            $latencyMs = $this->elapsedMs($startedAt);

            Log::error('MUSE API timeout or connection error.', [
                'message_id' => $message->messageId,
                'sender_id' => $message->senderId,
                'muse_ms' => $latencyMs,
                'error' => $exception->getMessage(),
            ]);

            return new MuseResponse(
                reply: $this->guardrails->fallbackReply(),
                status: 'muse_error',
                escalated: true,
                escalationReason: 'muse_timeout',
                guardrailFlags: ['muse_fallback_used'],
                latencyMs: $latencyMs,
                error: 'MUSE timeout/connection error: '.$exception->getMessage(),
            );
        } catch (Throwable $exception) {
            $latencyMs = $this->elapsedMs($startedAt);

            Log::error('MUSE API unexpected error.', [
                'message_id' => $message->messageId,
                'sender_id' => $message->senderId,
                'muse_ms' => $latencyMs,
                'error' => $exception->getMessage(),
            ]);

            return new MuseResponse(
                reply: $this->guardrails->fallbackReply(),
                status: 'muse_error',
                escalated: true,
                escalationReason: 'muse_unexpected_error',
                guardrailFlags: ['muse_fallback_used'],
                latencyMs: $latencyMs,
                error: 'MUSE unexpected error: '.$exception->getMessage(),
            );
        }
    }

    /**
     * Detects whether `MUSE_API_URL` targets this application's own `/api/muse/responder` route
     * so we can dispatch internally without deadlocking single-threaded local servers (`php artisan serve`).
     */
    private function isLocalMuseEndpoint(string $endpoint): bool
    {
        $path = '/'.trim((string) parse_url($endpoint, PHP_URL_PATH), '/');

        if ($path !== '/api/muse/responder') {
            return false;
        }

        $host = strtolower((string) parse_url($endpoint, PHP_URL_HOST));
        $appHost = strtolower((string) parse_url((string) config('app.url', ''), PHP_URL_HOST));

        return in_array($host, array_filter(['127.0.0.1', 'localhost', $appHost]), true);
    }

    /**
     * Dispatches an internal POST `/api/muse/responder` through the Laravel HTTP Kernel,
     * executing full authentication (`muse.token`), validation, and responder guardrails.
     *
     * @param  array<string, mixed>  $requestBody
     */
    private function dispatchInternal(
        string $endpoint,
        string $apiKey,
        array $requestBody,
        IncomingMessengerMessage $message,
        int $startedAt,
    ): MuseResponse {
        $app = $this->app ?? app();
        $kernel = $this->kernel ?? $app->make(Kernel::class);
        $previousRequest = $app->bound('request') ? $app->make('request') : null;

        try {
            $token = $apiKey !== '' ? $apiKey : trim((string) config('app.api_token', ''));
            $path = '/'.trim((string) parse_url($endpoint, PHP_URL_PATH), '/');
            $server = [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ];

            if ($token !== '') {
                $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
            }

            $subRequest = Request::create(
                uri: $path,
                method: 'POST',
                parameters: [],
                cookies: [],
                files: [],
                server: $server,
                content: json_encode($requestBody, JSON_THROW_ON_ERROR),
            );

            $response = $kernel->handle($subRequest);
            $latencyMs = $this->elapsedMs($startedAt);
            $statusCode = $response->getStatusCode();

            if ($statusCode < 200 || $statusCode >= 300) {
                Log::error('Internal MUSE endpoint returned a non-success HTTP status.', [
                    'message_id' => $message->messageId,
                    'sender_id' => $message->senderId,
                    'status' => $statusCode,
                    'muse_ms' => $latencyMs,
                ]);

                return new MuseResponse(
                    reply: $this->guardrails->fallbackReply(),
                    status: 'muse_error',
                    escalated: true,
                    escalationReason: 'muse_http_error',
                    guardrailFlags: ['muse_fallback_used'],
                    latencyMs: $latencyMs,
                    error: 'MUSE returned HTTP '.$statusCode,
                );
            }

            $payload = json_decode((string) $response->getContent(), true);

            return $this->finalizePayload($payload, $message, $latencyMs, $statusCode);
        } catch (Throwable $exception) {
            $latencyMs = $this->elapsedMs($startedAt);

            Log::error('Internal MUSE endpoint unexpected error.', [
                'message_id' => $message->messageId,
                'sender_id' => $message->senderId,
                'muse_ms' => $latencyMs,
                'error' => $exception->getMessage(),
            ]);

            return new MuseResponse(
                reply: $this->guardrails->fallbackReply(),
                status: 'muse_error',
                escalated: true,
                escalationReason: 'muse_unexpected_error',
                guardrailFlags: ['muse_fallback_used'],
                latencyMs: $latencyMs,
                error: 'MUSE unexpected error: '.$exception->getMessage(),
            );
        } finally {
            if ($previousRequest !== null) {
                $app->instance('request', $previousRequest);
                Facade::clearResolvedInstance('request');
            }
        }
    }

    private function finalizePayload(
        mixed $payload,
        IncomingMessengerMessage $message,
        int $latencyMs,
        int $statusCode,
    ): MuseResponse {
        if (! is_array($payload)) {
            Log::error('MUSE API returned a non-JSON payload.', [
                'message_id' => $message->messageId,
                'sender_id' => $message->senderId,
                'status' => $statusCode,
                'muse_ms' => $latencyMs,
            ]);

            return new MuseResponse(
                reply: $this->guardrails->fallbackReply(),
                status: 'muse_error',
                escalated: true,
                escalationReason: 'muse_invalid_response',
                guardrailFlags: ['muse_fallback_used'],
                latencyMs: $latencyMs,
                error: 'MUSE returned a non-JSON response.',
            );
        }

        [$rawReply, $museEscalated, $museReason] = $this->extractPayload($payload);

        $guardedResponse = $this->guardrails->enforceOnReply(
            rawReply: $rawReply,
            museEscalated: $museEscalated,
            museReason: $museReason,
            latencyMs: $latencyMs,
        );

        if (in_array('blocked_unverified_data_or_folio', $guardedResponse->guardrailFlags, true)) {
            Log::warning('MUSE output guardrail blocked an unverified claim or folio.', [
                'message_id' => $message->messageId,
                'sender_id' => $message->senderId,
                'muse_ms' => $latencyMs,
                'guardrail_flags' => $guardedResponse->guardrailFlags,
            ]);
        }

        return $guardedResponse;
    }

    /**
     * Extracts reply text and escalation flags from supported MUSE response shapes.
     *
     * @param  array<string, mixed>  $payload
     * @return array{0: string, 1: bool, 2: ?string}
     */
    private function extractPayload(array $payload): array
    {
        $body = isset($payload['data']) && is_array($payload['data']) ? $payload['data'] : $payload;

        $reply = $body['reply']
            ?? $body['response']
            ?? $body['message']
            ?? data_get($body, 'choices.0.message.content')
            ?? '';

        $escalated = (bool) (
            $body['escalated']
            ?? $body['requires_human']
            ?? $body['handoff']
            ?? (($body['status'] ?? null) === 'escalated')
        );

        $reason = $body['escalation_reason'] ?? $body['reason'] ?? null;

        return [
            is_string($reply) ? $reply : '',
            $escalated,
            is_string($reason) && trim($reason) !== '' ? trim($reason) : null,
        ];
    }

    private function elapsedMs(int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
