<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    public function test_dashboard_shows_the_latest_report_and_escapes_its_content(): void
    {
        $this->fakeRows([
            ['id' => 'a', 'created_at' => '2026-12-01 00:00:00', 'data' => json_encode(['request_id' => 'R1', 'mes' => 'Septiembre 2026'])],
            ['id' => 'b', 'created_at' => '2026-12-05 00:00:00', 'data' => json_encode(['request_id' => 'R2', 'mes' => 'Diciembre 2026', 'nota' => '<script>alert(1)</script>'])],
        ]);

        $this->withoutVite()->get('/dashboard')
            ->assertOk()
            ->assertViewHas('report', fn (array $report): bool => $report['row_id'] === 'b')
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_chart_data_is_valid_json(): void
    {
        $this->fakeRows([
            ['id' => 'a', 'created_at' => '2026-12-05 00:00:00', 'data' => json_encode(['request_id' => 'R1', 'fecha_reporte' => '2026-12-01', 'categorias' => ['</script>' => 10]])],
        ]);

        $html = $this->withoutVite()->get('/dashboard')->getContent();
        preg_match('#<script type="application/json" id="chart-data">(.*?)</script>#s', $html, $matches);

        $this->assertSame(['</script>'], json_decode($matches[1], true)['categories']['labels']);
    }

    public function test_unknown_report_returns_not_found(): void
    {
        $this->fakeRows([]);

        $this->withoutVite()->get('/dashboard?reporte=missing')->assertNotFound();
    }

    public function test_dashboard_displays_messenger_interactions_and_detail_safely(): void
    {
        $this->fakeRows([
            ['id' => 'fin-1', 'created_at' => '2026-12-05 00:00:00', 'data' => json_encode(['request_id' => 'R2', 'mes' => 'Diciembre 2026'])],
            [
                'id' => 'msg-1',
                'created_at' => '2026-12-06 01:20:00',
                'data' => json_encode([
                    'request_id' => 'messenger:m_dash_1',
                    'canal' => 'messenger',
                    'messenger' => [
                        'sender_id' => 'psid_dash_1',
                        'message_id' => 'm_dash_1',
                        'incoming_message' => 'Hola <script>alert(2)</script>',
                        'reply_message' => 'Te canalizo con un especialista.',
                        'status' => 'escalated',
                        'escalated' => true,
                        'escalation_reason' => 'human_or_sensitive_request',
                        'total_latency_ms' => 240,
                    ],
                ]),
            ],
        ]);

        $this->withoutVite()->get('/dashboard')
            ->assertOk()
            ->assertViewHas('report', fn (array $report): bool => $report['row_id'] === 'fin-1')
            ->assertSee('Interacciones Messenger')
            ->assertSee('psid_dash_1')
            ->assertDontSee('<script>alert(2)</script>', false);

        $this->withoutVite()->get('/dashboard?reporte=msg-1')
            ->assertOk()
            ->assertViewHas('report', fn (array $report): bool => $report['row_id'] === 'msg-1' && $report['is_messenger'])
            ->assertSee('psid_dash_1')
            ->assertSee('Escalada a humano')
            ->assertDontSee('<script>alert(2)</script>', false);
    }

    /**
     * The query is faked so these tests run without a database driver.
     *
     * @param  array<int, array<string, string>>  $rows
     */
    private function fakeRows(array $rows): void
    {
        DB::shouldReceive('table->select->get')->andReturn(collect($rows)->map(fn (array $row): object => (object) $row));
    }
}
