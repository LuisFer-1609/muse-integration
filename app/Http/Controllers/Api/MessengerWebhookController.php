<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessMessengerMessage;
use App\Services\Messenger\IncomingMessengerMessage;
use App\Services\Messenger\MessengerIdempotency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class MessengerWebhookController extends Controller
{
    public function __construct(
        private readonly MessengerIdempotency $idempotency,
    ) {}

    /**
     * Handles Meta Messenger Webhook verification (`GET /api/webhooks/messenger`).
     */
    public function verify(Request $request): Response|JsonResponse
    {
        $mode = $request->query('hub_mode', $request->query('hub.mode'));
        $verifyToken = $request->query('hub_verify_token', $request->query('hub.verify_token'));
        $challenge = $request->query('hub_challenge', $request->query('hub.challenge'));

        $expectedToken = (string) config('services.messenger.verify_token', '');

        if (
            $expectedToken === ''
            || $mode !== 'subscribe'
            || ! is_string($verifyToken)
            || ! hash_equals($expectedToken, $verifyToken)
            || ! is_string($challenge)
            || $challenge === ''
        ) {
            return response()->json(['message' => 'Webhook verification failed.'], 403);
        }

        return response($challenge, 200, ['Content-Type' => 'text/plain']);
    }

    /**
     * Receives Meta Messenger webhook events (`POST /api/webhooks/messenger`),
     * enforces idempotency by `message.mid`, ignores non-relevant/echo events,
     * and responds quickly with `200 OK`.
     */
    public function handle(Request $request): JsonResponse
    {
        if (! $this->hasValidSignature($request)) {
            Log::warning('Rejected Messenger webhook request due to invalid signature.', [
                'ip' => $request->ip(),
            ]);

            return response()->json(['message' => 'Invalid webhook signature.'], 403);
        }

        if ($request->input('object') !== 'page') {
            return response()->json([
                'status' => 'ignored',
                'accepted' => 0,
                'duplicates' => 0,
                'ignored' => 1,
            ], 200);
        }

        $entries = $request->input('entry', []);

        if (! is_array($entries)) {
            return response()->json([
                'status' => 'ignored',
                'accepted' => 0,
                'duplicates' => 0,
                'ignored' => 1,
            ], 200);
        }

        $accepted = 0;
        $duplicates = 0;
        $ignored = 0;
        $useAsyncQueue = (bool) config('services.messenger.async_queue', false);

        foreach ($entries as $entry) {
            if (! is_array($entry) || ! is_array($entry['messaging'] ?? null)) {
                $ignored++;

                continue;
            }

            foreach ($entry['messaging'] as $event) {
                if (! is_array($event)) {
                    $ignored++;

                    continue;
                }

                $incoming = IncomingMessengerMessage::fromEvent($event);

                if ($incoming === null) {
                    $ignored++;

                    continue;
                }

                if (! $this->idempotency->claim($incoming)) {
                    $duplicates++;

                    continue;
                }

                if ($useAsyncQueue) {
                    ProcessMessengerMessage::dispatch($incoming);
                } else {
                    ProcessMessengerMessage::dispatchAfterResponse($incoming);
                }

                $accepted++;
            }
        }

        return response()->json([
            'status' => 'ok',
            'accepted' => $accepted,
            'duplicates' => $duplicates,
            'ignored' => $ignored,
        ], 200);
    }

    /**
     * Validates `X-Hub-Signature-256` when `services.messenger.app_secret` is configured.
     */
    private function hasValidSignature(Request $request): bool
    {
        $appSecret = (string) config('services.messenger.app_secret', '');

        if ($appSecret === '') {
            return true;
        }

        $signatureHeader = (string) $request->header('X-Hub-Signature-256', '');

        if (! str_starts_with($signatureHeader, 'sha256=')) {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $appSecret);

        return hash_equals($expected, $signatureHeader);
    }
}
