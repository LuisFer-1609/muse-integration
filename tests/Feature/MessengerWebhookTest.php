<?php

namespace Tests\Feature;

use App\Models\Report;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MessengerWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.api_token', 'test-api-token');
        Config::set('services.reports_api.token', 'test-api-token');
        Config::set('services.reports_api.url', null);
        Config::set('services.messenger.verify_token', 'test-verify-token');
        Config::set('services.messenger.page_access_token', 'test-page-token');
        Config::set('services.messenger.app_secret', null);
        Config::set('services.messenger.graph_api_url', 'https://graph.facebook.com');
        Config::set('services.messenger.graph_api_version', 'v21.0');
        Config::set('services.messenger.async_queue', false);
        Config::set('services.muse.endpoint', 'https://muse.internal.test/v1/chat');
        Config::set('services.muse.api_key', 'test-muse-key');
    }

    public function test_webhook_verification_returns_challenge_when_token_matches(): void
    {
        $response = $this->get('/api/webhooks/messenger?hub.mode=subscribe&hub.verify_token=test-verify-token&hub.challenge=challenge_12345');

        $response
            ->assertOk()
            ->assertSeeText('challenge_12345');

        $this->assertSame('challenge_12345', $response->getContent());
    }

    public function test_webhook_verification_rejects_invalid_token_or_mode(): void
    {
        $this->get('/api/webhooks/messenger?hub.mode=subscribe&hub.verify_token=wrong-token&hub.challenge=challenge_12345')
            ->assertForbidden();

        $this->get('/api/webhooks/messenger?hub.mode=unsubscribe&hub.verify_token=test-verify-token&hub.challenge=challenge_12345')
            ->assertForbidden();
    }

    public function test_webhook_validates_signature_when_app_secret_is_configured(): void
    {
        Config::set('services.messenger.app_secret', 'super-secret-app');

        Http::fake([
            'https://muse.internal.test/*' => Http::response(['reply' => 'Hola, puedo orientarte sobre nuestros servicios.'], 200),
            'https://graph.facebook.com/*' => Http::response(['recipient_id' => 'psid_sig', 'message_id' => 'm_out_sig'], 200),
        ]);

        $payload = $this->messengerPayload('psid_sig', 'm_sig_1', '¿Cuál es su horario de atención?');
        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);

        $this->call('POST', '/api/webhooks/messenger', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=invalid',
        ], $rawBody)->assertForbidden();

        $validSignature = 'sha256='.hash_hmac('sha256', $rawBody, 'super-secret-app');

        $this->call('POST', '/api/webhooks/messenger', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $validSignature,
        ], $rawBody)
            ->assertOk()
            ->assertJson(['status' => 'ok', 'accepted' => 1]);
    }

    public function test_webhook_ignores_echo_and_non_message_events_with_200_ok(): void
    {
        Http::fake();

        $payload = [
            'object' => 'page',
            'entry' => [
                [
                    'id' => 'page_001',
                    'time' => 1765000000000,
                    'messaging' => [
                        [
                            'sender' => ['id' => 'page_001'],
                            'recipient' => ['id' => 'psid_001'],
                            'timestamp' => 1765000000000,
                            'message' => [
                                'mid' => 'm_echo_1',
                                'text' => 'Eco propio',
                                'is_echo' => true,
                            ],
                        ],
                        [
                            'sender' => ['id' => 'psid_001'],
                            'recipient' => ['id' => 'page_001'],
                            'timestamp' => 1765000001000,
                            'delivery' => ['mids' => ['m_prev_1']],
                        ],
                        [
                            'sender' => ['id' => 'psid_001'],
                            'recipient' => ['id' => 'page_001'],
                            'timestamp' => 1765000002000,
                            'read' => ['watermark' => 1765000001500],
                        ],
                    ],
                ],
            ],
        ];

        $this->postJson('/api/webhooks/messenger', $payload)
            ->assertOk()
            ->assertJson([
                'status' => 'ok',
                'accepted' => 0,
                'duplicates' => 0,
                'ignored' => 3,
            ]);

        Http::assertNothingSent();
        $this->assertDatabaseCount('reportes', 0);
        $this->assertDatabaseCount('messenger_processed_messages', 0);
    }

    public function test_receives_message_queries_muse_replies_via_messenger_and_persists_report(): void
    {
        Http::fake([
            'https://muse.internal.test/*' => Http::response([
                'reply' => 'Hola, nuestro horario de atención general es de lunes a viernes de 9:00 a 18:00.',
                'escalated' => false,
            ], 200),
            'https://graph.facebook.com/*' => Http::response([
                'recipient_id' => 'psid_1001',
                'message_id' => 'm_reply_1001',
            ], 200),
        ]);

        $payload = $this->messengerPayload('psid_1001', 'm_in_1001', 'Hola, ¿cuál es el horario de atención?');

        $this->postJson('/api/webhooks/messenger', $payload)
            ->assertOk()
            ->assertJson([
                'status' => 'ok',
                'accepted' => 1,
                'duplicates' => 0,
                'ignored' => 0,
            ]);

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->url() === 'https://muse.internal.test/v1/chat'
                && $request->hasHeader('Authorization', 'Bearer test-muse-key')
                && $request['channel'] === 'messenger'
                && $request['sender_id'] === 'psid_1001'
                && $request['message_id'] === 'm_in_1001'
                && $request['message'] === 'Hola, ¿cuál es el horario de atención?';
        });

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->url() === 'https://graph.facebook.com/v21.0/me/messages'
                && $request->hasHeader('Authorization', 'Bearer test-page-token')
                && $request['messaging_type'] === 'RESPONSE'
                && $request['recipient']['id'] === 'psid_1001'
                && str_contains((string) $request['message']['text'], 'horario de atención general');
        });

        $this->assertDatabaseCount('reportes', 1);
        $report = Report::query()->firstOrFail();

        $this->assertSame('messenger:m_in_1001', $report->data['request_id']);
        $this->assertSame('messenger', $report->data['canal']);
        $this->assertSame('psid_1001', $report->data['messenger']['sender_id']);
        $this->assertSame('m_in_1001', $report->data['messenger']['message_id']);
        $this->assertSame('m_reply_1001', $report->data['messenger']['reply_message_id']);
        $this->assertSame('answered', $report->data['messenger']['status']);
        $this->assertFalse($report->data['messenger']['escalated']);
        $this->assertIsInt($report->data['messenger']['muse_ms']);
        $this->assertIsInt($report->data['messenger']['messenger_ms']);
        $this->assertNull($report->data['messenger']['error']);

        $this->assertDatabaseHas('messenger_processed_messages', [
            'message_id' => 'm_in_1001',
            'sender_id' => 'psid_1001',
            'status' => 'answered',
            'report_id' => $report->id,
        ]);

        $this->withoutVite()
            ->get('/dashboard?vista=mensajes')
            ->assertOk()
            ->assertSee('psid_1001')
            ->assertSee('m_in_1001')
            ->assertSee('Respondida');

        $this->withoutVite()
            ->get('/dashboard?reporte='.$report->id)
            ->assertOk()
            ->assertSee('psid_1001')
            ->assertSee('m_in_1001')
            ->assertSee('Respondida');
    }

    public function test_idempotency_prevents_duplicate_replies_and_duplicate_reports_for_same_mid(): void
    {
        Http::fake([
            'https://muse.internal.test/*' => Http::response(['reply' => 'Respuesta única de MUSE.'], 200),
            'https://graph.facebook.com/*' => Http::response(['recipient_id' => 'psid_dup', 'message_id' => 'm_reply_dup'], 200),
        ]);

        $payload = $this->messengerPayload('psid_dup', 'm_dup_999', '¿Cómo funciona MUSE?');

        $this->postJson('/api/webhooks/messenger', $payload)
            ->assertOk()
            ->assertJson(['accepted' => 1, 'duplicates' => 0]);

        $this->postJson('/api/webhooks/messenger', $payload)
            ->assertOk()
            ->assertJson(['accepted' => 0, 'duplicates' => 1]);

        Http::assertSentCount(2);
        $this->assertDatabaseCount('reportes', 1);
        $this->assertDatabaseCount('messenger_processed_messages', 1);
    }

    public function test_guardrails_escalate_unverified_private_data_requests_without_inventing_data(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['recipient_id' => 'psid_esc', 'message_id' => 'm_reply_esc'], 200),
        ]);

        $payload = $this->messengerPayload('psid_esc', 'm_esc_1', '¿Cuál es mi saldo y el número de folio de mi trámite?');

        $this->postJson('/api/webhooks/messenger', $payload)
            ->assertOk()
            ->assertJson(['accepted' => 1]);

        Http::assertNotSent(fn (HttpClientRequest $request): bool => str_starts_with($request->url(), 'https://muse.internal.test'));
        Http::assertSent(fn (HttpClientRequest $request): bool => $request->url() === 'https://graph.facebook.com/v21.0/me/messages');

        $report = Report::query()->firstOrFail();

        $this->assertSame('escalated', $report->data['messenger']['status']);
        $this->assertTrue($report->data['messenger']['escalated']);
        $this->assertSame('unverified_private_data_requested', $report->data['messenger']['escalation_reason']);
        $this->assertContains('blocked_unverified_private_data_query', $report->data['messenger']['guardrail_flags']);
    }

    public function test_guardrails_block_fabricated_folio_returned_by_muse_and_escalate(): void
    {
        Http::fake([
            'https://muse.internal.test/*' => Http::response([
                'reply' => 'Listo, tu pago fue aprobado con folio #FOL-998877.',
                'escalated' => false,
            ], 200),
            'https://graph.facebook.com/*' => Http::response(['recipient_id' => 'psid_fab', 'message_id' => 'm_reply_fab'], 200),
        ]);

        $payload = $this->messengerPayload('psid_fab', 'm_fab_1', '¿Me puedes ayudar con una aclaración general?');

        $this->postJson('/api/webhooks/messenger', $payload)->assertOk();

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->url() === 'https://graph.facebook.com/v21.0/me/messages'
                && ! str_contains((string) $request['message']['text'], 'FOL-998877');
        });

        $report = Report::query()->firstOrFail();

        $this->assertSame('escalated', $report->data['messenger']['status']);
        $this->assertTrue($report->data['messenger']['escalated']);
        $this->assertSame('guardrail_blocked_unverified_claim', $report->data['messenger']['escalation_reason']);
        $this->assertContains('blocked_unverified_data_or_folio', $report->data['messenger']['guardrail_flags']);
    }

    public function test_muse_timeout_sends_fallback_reply_and_persists_error_traceability(): void
    {
        Http::fake([
            'https://muse.internal.test/*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
            'https://graph.facebook.com/*' => Http::response(['recipient_id' => 'psid_timeout', 'message_id' => 'm_reply_timeout'], 200),
        ]);

        $payload = $this->messengerPayload('psid_timeout', 'm_timeout_1', '¿Qué beneficios incluye el plan?');

        $this->postJson('/api/webhooks/messenger', $payload)
            ->assertOk()
            ->assertJson(['accepted' => 1]);

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->url() === 'https://graph.facebook.com/v21.0/me/messages'
                && str_contains((string) $request['message']['text'], 'agente humano');
        });

        $report = Report::query()->firstOrFail();

        $this->assertSame('muse_error', $report->data['messenger']['status']);
        $this->assertTrue($report->data['messenger']['escalated']);
        $this->assertSame('muse_timeout', $report->data['messenger']['escalation_reason']);
        $this->assertStringContainsString('Operation timed out', (string) $report->data['messenger']['error']);
        $this->assertIsInt($report->data['messenger']['total_latency_ms']);
    }

    public function test_messenger_send_failure_still_persists_report_with_delivery_error(): void
    {
        Http::fake([
            'https://muse.internal.test/*' => Http::response(['reply' => 'Con gusto te comparto la guía general.'], 200),
            'https://graph.facebook.com/*' => Http::response([
                'error' => ['message' => 'Invalid OAuth access token.'],
            ], 500),
        ]);

        $payload = $this->messengerPayload('psid_fail', 'm_send_fail_1', '¿Tienen guía de inicio?');

        $this->postJson('/api/webhooks/messenger', $payload)
            ->assertOk()
            ->assertJson(['accepted' => 1]);

        $report = Report::query()->firstOrFail();

        $this->assertSame('delivery_error', $report->data['messenger']['status']);
        $this->assertSame('failed', $report->data['messenger']['delivery_status']);
        $this->assertTrue($report->data['messenger']['escalated']);
        $this->assertStringContainsString('Invalid OAuth access token', (string) $report->data['messenger']['error']);

        $this->assertSame(1, DB::table('reportes')->count());
    }

    public function test_persists_report_to_external_reports_api_with_expected_headers_and_data_wrapper(): void
    {
        Config::set('services.reports_api.url', 'https://muse.exoasistent.com/api/reportes');
        Config::set('services.reports_api.token', 'external-api-token');

        Http::fake([
            'https://muse.internal.test/*' => Http::response(['reply' => 'Información general verificada.'], 200),
            'https://graph.facebook.com/*' => Http::response(['recipient_id' => 'psid_ext', 'message_id' => 'm_reply_ext'], 200),
            'https://muse.exoasistent.com/api/reportes' => Http::response([
                'message' => 'Reporte creado exitosamente',
                'id' => '11111111-1111-4111-8111-111111111111',
            ], 201),
        ]);

        $payload = $this->messengerPayload('psid_ext', 'm_ext_1', '¿Qué canales oficiales tienen?');

        $this->postJson('/api/webhooks/messenger', $payload)
            ->assertOk()
            ->assertJson(['accepted' => 1]);

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->url() === 'https://muse.exoasistent.com/api/reportes'
                && $request->hasHeader('Api-Token', 'external-api-token')
                && $request->hasHeader('Accept', 'application/json')
                && str_contains((string) $request->header('Content-Type')[0], 'application/json')
                && ($request['data']['request_id'] ?? null) === 'messenger:m_ext_1'
                && ($request['data']['canal'] ?? null) === 'messenger'
                && is_int($request['data']['messenger']['muse_ms'] ?? null)
                && is_int($request['data']['messenger']['messenger_ms'] ?? null);
        });

        $this->assertDatabaseHas('messenger_processed_messages', [
            'message_id' => 'm_ext_1',
            'status' => 'answered',
            'report_id' => '11111111-1111-4111-8111-111111111111',
        ]);
    }

    public function test_external_reports_api_failure_does_not_break_webhook_200_response(): void
    {
        Config::set('services.reports_api.url', 'https://muse.exoasistent.com/api/reportes');
        Config::set('services.reports_api.token', 'external-api-token');

        Http::fake([
            'https://muse.internal.test/*' => Http::response(['reply' => 'Respuesta general.'], 200),
            'https://graph.facebook.com/*' => Http::response(['recipient_id' => 'psid_ext_fail', 'message_id' => 'm_reply_ext_fail'], 200),
            'https://muse.exoasistent.com/api/reportes' => Http::response(['message' => 'Server Error'], 500),
        ]);

        $payload = $this->messengerPayload('psid_ext_fail', 'm_ext_fail_1', '¿Cómo contacto a soporte?');

        $this->postJson('/api/webhooks/messenger', $payload)
            ->assertOk()
            ->assertJson(['status' => 'ok', 'accepted' => 1]);

        $this->assertDatabaseHas('messenger_processed_messages', [
            'message_id' => 'm_ext_fail_1',
            'status' => 'answered',
            'report_id' => null,
        ]);
    }

    public function test_reports_api_endpoint_requires_valid_api_token_and_persists_wrapped_data(): void
    {
        $this->postJson('/api/reportes', ['data' => ['request_id' => 'R-UNAUTH']])
            ->assertUnauthorized();

        $this->withHeaders([
            'Api-Token' => 'test-api-token',
            'Accept' => 'application/json',
        ])->postJson('/api/reportes', [
            'data' => [
                'request_id' => 'R-AUTH-1',
                'canal' => 'messenger',
                'messenger' => [
                    'sender_id' => 'psid_direct',
                    'message_id' => 'm_direct_1',
                    'incoming_message' => 'Hola',
                    'reply_message' => 'Hola, ¿en qué puedo ayudarte?',
                    'status' => 'answered',
                    'muse_ms' => 95,
                    'messenger_ms' => 70,
                ],
            ],
        ])
            ->assertCreated()
            ->assertJson(['message' => 'Reporte creado exitosamente']);

        $this->assertDatabaseCount('reportes', 1);
    }

    /**
     * @return array<string, mixed>
     */
    private function messengerPayload(string $senderId, string $messageId, string $text): array
    {
        return [
            'object' => 'page',
            'entry' => [
                [
                    'id' => 'page_987654',
                    'time' => 1765000000000,
                    'messaging' => [
                        [
                            'sender' => ['id' => $senderId],
                            'recipient' => ['id' => 'page_987654'],
                            'timestamp' => 1765000000000,
                            'message' => [
                                'mid' => $messageId,
                                'text' => $text,
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
