<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Services\Messenger\IncomingMessengerMessage;
use App\Services\Muse\MuseClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MuseResponderEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.url', 'http://127.0.0.1:8000');
        Config::set('app.api_token', 'test-api-token');
        Config::set('services.reports_api.token', 'test-api-token');
        Config::set('services.reports_api.url', null);
        Config::set('services.muse.endpoint', 'http://127.0.0.1:8000/api/muse/responder');
        Config::set('services.muse.api_key', 'test-muse-secret');
        Config::set('services.muse.assistant_name', 'MUSE');
        Config::set('services.muse.business_name', 'FOKIN GAMES');
        Config::set('services.muse.support_hours', 'lunes a sábado de 10:00 a 19:00');
        Config::set('services.muse.provider.url', null);
        Config::set('services.muse.provider.api_key', null);
        Config::set('services.messenger.page_access_token', 'test-page-token');
        Config::set('services.messenger.app_secret', null);
        Config::set('services.messenger.async_queue', false);
    }

    public function test_endpoint_requires_valid_bearer_or_api_token(): void
    {
        $this->postJson('/api/muse/responder', ['message' => 'Hola'])
            ->assertUnauthorized();

        $this->withToken('wrong-token')
            ->postJson('/api/muse/responder', ['message' => 'Hola'])
            ->assertUnauthorized();

        $this->withToken('test-muse-secret')
            ->postJson('/api/muse/responder', ['message' => 'Hola'])
            ->assertOk()
            ->assertJsonPath('escalated', false)
            ->assertJsonPath('intent', 'greeting');

        $this->withHeaders(['Api-Token' => 'test-api-token'])
            ->postJson('/api/muse/responder', ['message' => '¿Cuál es su horario?'])
            ->assertOk()
            ->assertJsonPath('escalated', false)
            ->assertJsonPath('intent', 'hours');
    }

    public function test_endpoint_returns_422_on_missing_empty_or_invalid_payload(): void
    {
        $this->withToken('test-muse-secret')
            ->postJson('/api/muse/responder', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['message']);

        $this->withToken('test-muse-secret')
            ->postJson('/api/muse/responder', ['message' => '    '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['message']);

        $this->withToken('test-muse-secret')
            ->postJson('/api/muse/responder', [
                'message' => 'Hola',
                'history' => [
                    ['role' => 'invalid_role', 'content' => 'texto'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['history.0.role']);
    }

    public function test_endpoint_returns_guarded_base_response_with_expected_json_shape(): void
    {
        $response = $this->withToken('test-muse-secret')
            ->postJson('/api/muse/responder', [
                'message' => '¿Qué horario de atención tienen?',
                'sender_id' => 'psid_fokin_1',
                'message_id' => 'm_fokin_1',
                'channel' => 'messenger',
            ]);

        $response
            ->assertOk()
            ->assertJsonStructure([
                'reply',
                'escalated',
                'escalation_reason',
                'intent',
                'guardrail_flags',
                'source',
            ])
            ->assertJson([
                'escalated' => false,
                'escalation_reason' => null,
                'intent' => 'hours',
                'source' => 'muse_base',
            ]);

        $this->assertStringContainsString('FOKIN GAMES', (string) $response->json('reply'));
        $this->assertStringContainsString('10:00 a 19:00', (string) $response->json('reply'));
    }

    public function test_endpoint_escalates_private_data_or_human_requests_via_guardrails(): void
    {
        $privateQuery = $this->withToken('test-muse-secret')
            ->postJson('/api/muse/responder', [
                'message' => '¿Cuál es mi saldo y mi número de folio?',
            ]);

        $privateQuery
            ->assertOk()
            ->assertJson([
                'escalated' => true,
                'escalation_reason' => 'unverified_private_data_requested',
                'intent' => 'private_account_query',
                'source' => 'guardrails',
            ]);

        $humanRequest = $this->withToken('test-muse-secret')
            ->postJson('/api/muse/responder', [
                'message' => 'Quiero hablar con un asesor humano por un cargo no reconocido',
            ]);

        $humanRequest
            ->assertOk()
            ->assertJson([
                'escalated' => true,
                'escalation_reason' => 'human_or_sensitive_request',
                'intent' => 'human_escalation',
                'source' => 'guardrails',
            ]);
    }

    public function test_endpoint_supports_optional_external_provider_and_enforces_output_guardrails(): void
    {
        Config::set('services.muse.provider.url', 'https://llm.provider.test/v1/chat/completions');
        Config::set('services.muse.provider.api_key', 'provider-secret-key');
        Config::set('services.muse.provider.model', 'gpt-4o-mini');

        Http::fake([
            'https://llm.provider.test/*' => Http::sequence()
                ->push([
                    'choices' => [
                        ['message' => ['content' => 'En FOKIN GAMES manejamos consolas y videojuegos populares.']],
                    ],
                ], 200)
                ->push([
                    'choices' => [
                        ['message' => ['content' => 'Tu pago fue aprobado con folio #FG-884422.']],
                    ],
                ], 200)
                ->pushStatus(503),
        ]);

        $safe = $this->withToken('test-muse-secret')
            ->postJson('/api/muse/responder', [
                'message' => '¿Qué tipo de juegos manejan?',
                'history' => [
                    ['role' => 'user', 'content' => 'Hola'],
                    ['role' => 'assistant', 'content' => '¡Hola! ¿En qué te ayudo?'],
                ],
            ]);

        $safe
            ->assertOk()
            ->assertJson([
                'reply' => 'En FOKIN GAMES manejamos consolas y videojuegos populares.',
                'escalated' => false,
                'escalation_reason' => null,
                'intent' => 'provider_response',
                'source' => 'provider',
            ]);

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->url() === 'https://llm.provider.test/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer provider-secret-key')
                && $request['model'] === 'gpt-4o-mini'
                && count($request['messages']) >= 3;
        });

        $blocked = $this->withToken('test-muse-secret')
            ->postJson('/api/muse/responder', ['message' => '¿Cómo puedo consultar una aclaración general?']);

        $blocked
            ->assertOk()
            ->assertJson([
                'escalated' => true,
                'escalation_reason' => 'guardrail_blocked_unverified_claim',
                'source' => 'provider',
            ]);
        $this->assertStringNotContainsString('FG-884422', (string) $blocked->json('reply'));

        $fallback = $this->withToken('test-muse-secret')
            ->postJson('/api/muse/responder', ['message' => '¿Tienen promociones generales?']);

        $fallback
            ->assertOk()
            ->assertJson([
                'escalated' => true,
                'escalation_reason' => 'muse_provider_http_error',
                'intent' => 'provider_fallback',
                'source' => 'provider_fallback',
            ]);
    }

    public function test_endpoint_handles_external_provider_timeout_gracefully(): void
    {
        Config::set('services.muse.provider.url', 'https://llm.provider.test/v1/chat/completions');

        Http::fake([
            'https://llm.provider.test/*' => fn () => throw new ConnectionException('Connection timed out'),
        ]);

        $this->withToken('test-muse-secret')
            ->postJson('/api/muse/responder', ['message' => 'Hola, ¿tienen catálogo?'])
            ->assertOk()
            ->assertJson([
                'escalated' => true,
                'escalation_reason' => 'muse_provider_timeout',
                'intent' => 'provider_fallback',
                'source' => 'provider_fallback',
            ]);
    }

    public function test_muse_client_and_messenger_webhook_consume_local_muse_endpoint_without_deadlock(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'recipient_id' => 'psid_fokin_live',
                'message_id' => 'm_reply_fokin_live',
            ], 200),
        ]);

        $client = app(MuseClient::class);
        $incoming = IncomingMessengerMessage::fromEvent([
            'sender' => ['id' => 'psid_fokin_direct'],
            'recipient' => ['id' => 'page_fokin'],
            'timestamp' => 1765000000000,
            'message' => [
                'mid' => 'm_fokin_client_1',
                'text' => 'Hola MUSE',
            ],
        ]);

        $this->assertNotNull($incoming);
        $directResponse = $client->respond($incoming);

        $this->assertSame('ok', $directResponse->status);
        $this->assertFalse($directResponse->escalated);
        $this->assertStringContainsString('FOKIN GAMES', $directResponse->reply);

        $webhookPayload = [
            'object' => 'page',
            'entry' => [
                [
                    'id' => 'page_fokin',
                    'time' => 1765000001000,
                    'messaging' => [
                        [
                            'sender' => ['id' => 'psid_fokin_live'],
                            'recipient' => ['id' => 'page_fokin'],
                            'timestamp' => 1765000001000,
                            'message' => [
                                'mid' => 'm_fokin_webhook_1',
                                'text' => 'Hola, ¿cuál es su horario de atención?',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->postJson('/api/webhooks/messenger', $webhookPayload)
            ->assertOk()
            ->assertJson(['status' => 'ok', 'accepted' => 1]);

        $report = Report::query()->firstOrFail();

        $this->assertSame('messenger:m_fokin_webhook_1', $report->data['request_id']);
        $this->assertSame('answered', $report->data['messenger']['status']);
        $this->assertFalse($report->data['messenger']['escalated']);
        $this->assertStringContainsString('FOKIN GAMES', (string) $report->data['messenger']['reply_message']);
    }
}
