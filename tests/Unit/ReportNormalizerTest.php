<?php

namespace Tests\Unit;

use App\ReportNormalizer;
use PHPUnit\Framework\TestCase;

class ReportNormalizerTest extends TestCase
{
    public function test_webhook_tests_without_request_id_are_hidden(): void
    {
        $reports = ReportNormalizer::normalize([
            $this->row('a', ['prueba' => 1]),
            $this->row('b', ['remitente' => 'cliente@ejemplo.com', 'resumen' => '...']),
        ]);

        $this->assertCount(0, $reports);
    }

    public function test_older_version_of_a_report_is_marked_as_superseded(): void
    {
        $reports = ReportNormalizer::normalize([
            $this->row('new', ['request_id' => 'R1', 'updated_at' => '2026-12-04T10:58:07-06:00'], '2026-12-04 10:58:07'),
            $this->row('old', ['request_id' => 'R1', 'updated_at' => '2026-12-04T10:34:32-06:00'], '2026-12-04 10:34:32'),
        ]);

        $this->assertSame(['old', 'new'], $reports->pluck('row_id')->all());
        $this->assertSame([true, false], $reports->pluck('is_superseded')->all());
    }

    public function test_week_keys_and_empty_categories_are_unified(): void
    {
        $report = ReportNormalizer::normalize([
            $this->row('a', ['request_id' => 'R1', 'categorias' => [], 'por_semana' => ['semana_2_08_14_dic' => 20, 'semana_1_01_07_dic' => 10]]),
        ])->first();

        $this->assertSame([10, 20], $report['weeks']);
        $this->assertSame([], $report['categories']);
        $this->assertNull($report['health']);
    }

    public function test_months_without_a_report_are_kept_as_gaps(): void
    {
        $months = ReportNormalizer::months(ReportNormalizer::normalize([
            $this->row('a', ['request_id' => 'R1', 'fecha_reporte' => '2026-09-30']),
            $this->row('b', ['request_id' => 'R2', 'fecha_reporte' => '2026-12-01']),
        ]));

        $this->assertSame(['2026-09', '2026-10', '2026-11', '2026-12'], $months->pluck('month')->all());
        $this->assertNull($months[1]['report']);
    }

    public function test_messenger_reports_are_normalized_and_do_not_override_financial_months(): void
    {
        $reports = ReportNormalizer::normalize([
            $this->row('fin-1', [
                'request_id' => 'R1',
                'fecha_reporte' => '2026-12-01',
                'ingresos' => 30000,
                'gastos_reales' => 12000,
            ], '2026-12-01 10:00:00'),
            $this->row('msg-1', [
                'request_id' => 'messenger:m_abc123',
                'canal' => 'messenger',
                'fecha_reporte' => '2026-12-06',
                'messenger' => [
                    'sender_id' => 'psid_777',
                    'message_id' => 'm_abc123',
                    'incoming_message' => 'Hola MUSE',
                    'reply_message' => 'Hola, ¿en qué te ayudo?',
                    'status' => 'answered',
                    'escalated' => false,
                    'muse_ms' => 190,
                    'messenger_ms' => 130,
                ],
            ], '2026-12-06 01:15:00'),
        ]);

        $messenger = $reports->firstWhere('row_id', 'msg-1');

        $this->assertTrue($messenger['is_messenger']);
        $this->assertSame('messenger', $messenger['channel']);
        $this->assertSame('psid_777', $messenger['messenger']['sender_id']);
        $this->assertSame('m_abc123', $messenger['messenger']['message_id']);
        $this->assertSame(190, $messenger['messenger']['muse_ms']);
        $this->assertSame(130, $messenger['messenger']['messenger_ms']);
        $this->assertSame(320, $messenger['messenger']['total_latency_ms']);

        $months = ReportNormalizer::months($reports);

        $this->assertCount(1, $months);
        $this->assertSame('fin-1', $months->first()['report']['row_id']);
        $this->assertSame(30000, $months->first()['report']['income']);
    }

    public function test_double_encoded_utf8_mojibake_is_repaired_without_altering_valid_utf8(): void
    {
        $corrupted = mb_convert_encoding('Hola MUSE, ¿cuál es su horario de atención general?', 'UTF-8', 'ISO-8859-1');

        $reports = ReportNormalizer::normalize([
            $this->row('msg-mojibake', [
                'request_id' => 'messenger:m_utf8_1',
                'canal' => 'messenger',
                'messenger' => [
                    'sender_id' => 'psid_utf8',
                    'message_id' => 'm_utf8_1',
                    'incoming_message' => $corrupted,
                    'reply_message' => '¡Hola! Atención de lunes a sábado.',
                    'status' => 'answered',
                ],
            ], '2026-12-06 14:16:06'),
        ]);

        $messenger = $reports->first()['messenger'];

        $this->assertSame('Hola MUSE, ¿cuál es su horario de atención general?', $messenger['incoming_message']);
        $this->assertSame('¡Hola! Atención de lunes a sábado.', $messenger['reply_message']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function row(string $id, array $data, string $createdAt = '2026-12-01 00:00:00'): object
    {
        return (object) ['id' => $id, 'data' => json_encode($data), 'created_at' => $createdAt];
    }
}
