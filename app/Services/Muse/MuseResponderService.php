<?php

namespace App\Services\Muse;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class MuseResponderService
{
    public function __construct(
        private readonly MuseGuardrails $guardrails,
    ) {}

    /**
     * Generates a guarded MUSE response for `POST /api/muse/responder`.
     *
     * @param  array{
     *     message: string,
     *     sender_id?: ?string,
     *     message_id?: ?string,
     *     channel?: ?string,
     *     model?: ?string,
     *     system_prompt?: ?string,
     *     constraints?: array<string, mixed>,
     *     history?: list<array{role: string, content: string}>
     * }  $input
     * @return array{
     *     reply: string,
     *     escalated: bool,
     *     escalation_reason: ?string,
     *     intent: string,
     *     guardrail_flags: list<string>,
     *     source: string
     * }
     */
    public function respond(array $input): array
    {
        $message = trim($input['message']);

        $preDecision = $this->guardrails->evaluateIncoming($message);

        if ($preDecision !== null) {
            return [
                'reply' => $preDecision->reply,
                'escalated' => true,
                'escalation_reason' => $preDecision->escalationReason,
                'intent' => $preDecision->escalationReason === 'unverified_private_data_requested'
                    ? 'private_account_query'
                    : 'human_escalation',
                'guardrail_flags' => $preDecision->guardrailFlags,
                'source' => 'guardrails',
            ];
        }

        $providerUrl = trim((string) config('services.muse.provider.url', ''));

        if ($providerUrl !== '') {
            return $this->respondFromProvider($providerUrl, $input);
        }

        return $this->respondLocally($message);
    }

    /**
     * Calls an optional external LLM/AI provider behind `/api/muse/responder` and enforces MUSE guardrails on output.
     *
     * @param  array<string, mixed>  $input
     * @return array{
     *     reply: string,
     *     escalated: bool,
     *     escalation_reason: ?string,
     *     intent: string,
     *     guardrail_flags: list<string>,
     *     source: string
     * }
     */
    private function respondFromProvider(string $providerUrl, array $input): array
    {
        $apiKey = trim((string) config('services.muse.provider.api_key', ''));
        $model = (string) ($input['model'] ?? config('services.muse.provider.model', config('services.muse.model', 'muse-default')));
        $timeout = max(1, (int) config('services.muse.provider.timeout', 12));
        $systemPrompt = trim((string) ($input['system_prompt'] ?? config('services.muse.system_prompt', '')));

        $messages = [];

        if ($systemPrompt !== '') {
            $messages[] = ['role' => 'system', 'content' => $systemPrompt];
        }

        foreach ((array) ($input['history'] ?? []) as $turn) {
            if (is_array($turn) && is_string($turn['role'] ?? null) && is_string($turn['content'] ?? null)) {
                $messages[] = [
                    'role' => $turn['role'],
                    'content' => trim($turn['content']),
                ];
            }
        }

        $messages[] = ['role' => 'user', 'content' => trim((string) $input['message'])];

        $startedAt = hrtime(true);

        try {
            $request = Http::acceptJson()
                ->asJson()
                ->timeout($timeout);

            if ($apiKey !== '') {
                $request = $request->withToken($apiKey);
            }

            $response = $request->post($providerUrl, [
                'model' => $model,
                'messages' => $messages,
                'temperature' => 0.3,
            ]);

            $latencyMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

            if (! $response->successful()) {
                Log::error('External MUSE provider returned non-success HTTP status.', [
                    'host' => parse_url($providerUrl, PHP_URL_HOST),
                    'status' => $response->status(),
                    'latency_ms' => $latencyMs,
                ]);

                return [
                    'reply' => $this->guardrails->fallbackReply(),
                    'escalated' => true,
                    'escalation_reason' => 'muse_provider_http_error',
                    'intent' => 'provider_fallback',
                    'guardrail_flags' => ['muse_provider_fallback_used'],
                    'source' => 'provider_fallback',
                ];
            }

            $payload = $response->json();
            $body = is_array($payload) && is_array($payload['data'] ?? null) ? $payload['data'] : (is_array($payload) ? $payload : []);

            $rawReply = $body['reply']
                ?? $body['response']
                ?? $body['message']
                ?? data_get($body, 'choices.0.message.content')
                ?? '';

            $providerEscalated = (bool) ($body['escalated'] ?? $body['requires_human'] ?? false);
            $providerReason = is_string($body['escalation_reason'] ?? null) ? $body['escalation_reason'] : null;

            $guarded = $this->guardrails->enforceOnReply(
                rawReply: is_string($rawReply) ? $rawReply : '',
                museEscalated: $providerEscalated,
                museReason: $providerReason,
                latencyMs: $latencyMs,
            );

            return [
                'reply' => $guarded->reply,
                'escalated' => $guarded->escalated,
                'escalation_reason' => $guarded->escalationReason,
                'intent' => $guarded->escalated ? 'escalated_response' : 'provider_response',
                'guardrail_flags' => $guarded->guardrailFlags,
                'source' => 'provider',
            ];
        } catch (ConnectionException $exception) {
            Log::error('External MUSE provider timed out or failed to connect.', [
                'host' => parse_url($providerUrl, PHP_URL_HOST),
                'error' => $exception->getMessage(),
            ]);

            return [
                'reply' => $this->guardrails->fallbackReply(),
                'escalated' => true,
                'escalation_reason' => 'muse_provider_timeout',
                'intent' => 'provider_fallback',
                'guardrail_flags' => ['muse_provider_fallback_used'],
                'source' => 'provider_fallback',
            ];
        } catch (Throwable $exception) {
            Log::error('External MUSE provider threw an unexpected error.', [
                'host' => parse_url($providerUrl, PHP_URL_HOST),
                'error' => $exception->getMessage(),
            ]);

            return [
                'reply' => $this->guardrails->fallbackReply(),
                'escalated' => true,
                'escalation_reason' => 'muse_provider_error',
                'intent' => 'provider_fallback',
                'guardrail_flags' => ['muse_provider_fallback_used'],
                'source' => 'provider_fallback',
            ];
        }
    }

    /**
     * Generates a deterministic, guardrail-safe MUSE base response when no external LLM provider is configured.
     *
     * @return array{
     *     reply: string,
     *     escalated: bool,
     *     escalation_reason: ?string,
     *     intent: string,
     *     guardrail_flags: list<string>,
     *     source: string
     * }
     */
    private function respondLocally(string $message): array
    {
        $normalized = trim((string) preg_replace('/\s+/', ' ', Str::ascii(mb_strtolower($message, 'UTF-8'))));
        $assistant = trim((string) config('services.muse.assistant_name', 'MUSE')) ?: 'MUSE';
        $business = trim((string) config('services.muse.business_name', config('app.name', 'MUSE'))) ?: 'MUSE';
        $hours = trim((string) config('services.muse.support_hours', 'lunes a viernes de 9:00 a 18:00'));

        [$intent, $rawReply] = match (true) {
            preg_match('/\b(hola|buenos dias|buenas tardes|buenas noches|hey|que tal|saludos)\b/u', $normalized) === 1 => [
                'greeting',
                "¡Hola! Soy {$assistant}, asistente virtual de {$business}. Puedo ayudarte con información general, horarios de atención o canalizarte con un asesor humano cuando necesites verificar un caso específico. ¿En qué te ayudo hoy?",
            ],
            preg_match('/\b(horario|horarios|hora|abren|cierran|abierto|atencion)\b/u', $normalized) === 1 => [
                'hours',
                "Nuestro horario general de atención en {$business} es de {$hours}. Si necesitas atención personalizada sobre un pedido o cuenta específica, dime y te canalizo con un asesor humano.",
            ],
            preg_match('/\b(gracias|muchas gracias|excelente|perfecto|adios|hasta luego|bye)\b/u', $normalized) === 1 => [
                'closing',
                "¡Con gusto! Si necesitas algo más en {$business}, aquí sigo disponible para ayudarte.",
            ],
            preg_match('/\b(servicios|ayuda|como funciona|que haces|informacion|catalogo|productos|juegos|precios|disponible|stock)\b/u', $normalized) === 1 => [
                'catalog_or_services',
                "En {$business} te puedo orientar con dudas generales, horarios y guía inicial de nuestros productos y servicios. Para confirmar precios vigentes, disponibilidad exacta o seguimiento de un pedido sin errores, puedo escalar tu mensaje con un asesor humano.",
            ],
            default => [
                'general_inquiry',
                "Gracias por escribir a {$business}. Recibí tu consulta y puedo orientarte con información general o horarios; si necesitas revisar datos específicos de tu cuenta, un pedido o una confirmación verificada, indícame que deseas hablar con un asesor humano y con gusto te canalizo.",
            ],
        };

        $guarded = $this->guardrails->enforceOnReply($rawReply);

        return [
            'reply' => $guarded->reply,
            'escalated' => $guarded->escalated,
            'escalation_reason' => $guarded->escalationReason,
            'intent' => $guarded->escalated ? 'escalated_response' : $intent,
            'guardrail_flags' => $guarded->guardrailFlags,
            'source' => 'muse_base',
        ];
    }
}
