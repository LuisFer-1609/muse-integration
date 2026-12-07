<?php

namespace Database\Factories;

use App\Models\Report;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Report>
 */
class ReportFactory extends Factory
{
    protected $model = Report::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => (string) Str::uuid(),
            'data' => [
                'request_id' => 'REQ-'.fake()->unique()->numerify('#####'),
                'fecha_reporte' => now()->format('Y-m-d'),
                'mes' => ucfirst(now()->locale('es')->translatedFormat('F Y')),
                'titular' => fake()->name(),
                'moneda' => 'MXN',
                'ingresos' => 25000.0,
                'gastos_reales' => 14500.0,
                'balance' => 10500.0,
                'salud_financiera_100' => 82,
            ],
        ];
    }

    /**
     * State representing a normalized Messenger + MUSE interaction report.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function messenger(array $overrides = []): static
    {
        return $this->state(function () use ($overrides): array {
            $messageId = $overrides['message_id'] ?? 'm_'.Str::random(16);
            $senderId = $overrides['sender_id'] ?? (string) fake()->numerify('##########');
            $timestamp = now()->toIso8601String();

            return [
                'data' => [
                    'request_id' => 'messenger:'.$messageId,
                    'canal' => 'messenger',
                    'tipo' => 'messenger_interaction',
                    'fecha_reporte' => now()->format('Y-m-d'),
                    'mes' => ucfirst(now()->locale('es')->translatedFormat('F Y')),
                    'titular' => 'Messenger · '.$senderId,
                    'periodo' => 'Messenger · '.now()->format('Y-m-d H:i:s').' UTC',
                    'moneda' => 'MXN',
                    'updated_at' => $timestamp,
                    'nota' => $overrides['reply_message'] ?? 'Respuesta de prueba de MUSE.',
                    'messenger' => array_merge([
                        'channel' => 'messenger',
                        'sender_id' => $senderId,
                        'recipient_id' => 'page_123456',
                        'message_id' => $messageId,
                        'incoming_message' => 'Hola MUSE, ¿qué servicios ofrecen?',
                        'reply_message' => 'Respuesta de prueba de MUSE.',
                        'reply_message_id' => 'm_reply_'.Str::random(10),
                        'status' => 'answered',
                        'escalated' => false,
                        'escalation_reason' => null,
                        'guardrail_flags' => [],
                        'muse_status' => 'ok',
                        'muse_latency_ms' => 145,
                        'delivery_status' => 'sent',
                        'delivery_latency_ms' => 110,
                        'total_latency_ms' => 260,
                        'error' => null,
                        'event_timestamp' => $timestamp,
                        'processed_at' => $timestamp,
                    ], $overrides),
                ],
            ];
        });
    }
}
