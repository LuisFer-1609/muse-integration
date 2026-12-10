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

        $this->withoutVite()->get('/dashboard?vista=finanzas')
            ->assertOk()
            ->assertViewHas('activeSection', 'finanzas')
            ->assertViewHas('report', fn (array $report): bool => $report['row_id'] === 'b')
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_chart_data_is_valid_json(): void
    {
        $this->fakeRows([
            ['id' => 'a', 'created_at' => '2026-12-05 00:00:00', 'data' => json_encode(['request_id' => 'R1', 'fecha_reporte' => '2026-12-01', 'categorias' => ['</script>' => 10]])],
        ]);

        $html = $this->withoutVite()->get('/dashboard?vista=finanzas')->getContent();
        preg_match('#<script type="application/json" id="chart-data">(.*?)</script>#s', $html, $matches);

        $this->assertSame(['</script>'], json_decode($matches[1], true)['categories']['labels']);
    }

    public function test_unknown_report_returns_not_found(): void
    {
        $this->fakeRows([]);

        $this->withoutVite()->get('/dashboard?reporte=missing')->assertNotFound();
    }

    public function test_dashboard_only_offers_github_qa_tab_and_keeps_finance_and_messenger_reachable_by_link(): void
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
                        'muse_ms' => 40,
                        'messenger_ms' => 200,
                        'total_latency_ms' => 240,
                    ],
                ]),
            ],
        ]);

        // Default `/dashboard` opens Gestión de Bugs and does not show the finance or Messenger tabs
        $this->withoutVite()->get('/dashboard')
            ->assertOk()
            ->assertViewHas('activeSection', 'github-qa')
            ->assertViewHas('report', null)
            ->assertDontSee('>Finanzas</a>', false)
            ->assertDontSee('<span>Mensajes (Messenger)</span>', false)
            ->assertDontSee('?vista=mensajes')
            ->assertDontSee('Interacciones Messenger · MUSE')
            ->assertDontSee('psid_dash_1');

        // Switching to `?vista=mensajes` opens the Messenger section safely
        $this->withoutVite()->get('/dashboard?vista=mensajes')
            ->assertOk()
            ->assertViewHas('activeSection', 'mensajes')
            ->assertViewHas('report', fn (array $report): bool => $report['row_id'] === 'msg-1' && $report['is_messenger'])
            ->assertSee('Interacciones Messenger · MUSE')
            ->assertSee('Volver a Finanzas')
            ->assertSee('psid_dash_1')
            ->assertSee('Escalada a humano')
            ->assertDontSee('<script>alert(2)</script>', false);

        // Direct link `?reporte=msg-1` automatically opens the Messenger section with its detail
        $this->withoutVite()->get('/dashboard?reporte=msg-1')
            ->assertOk()
            ->assertViewHas('activeSection', 'mensajes')
            ->assertViewHas('report', fn (array $report): bool => $report['row_id'] === 'msg-1' && $report['is_messenger'])
            ->assertSee('psid_dash_1')
            ->assertSee('Escalada a humano')
            ->assertSee('Volver a Finanzas')
            ->assertDontSee('<script>alert(2)</script>', false);

        // Direct link `?reporte=fin-1` opens Finanzas
        $this->withoutVite()->get('/dashboard?reporte=fin-1')
            ->assertOk()
            ->assertViewHas('activeSection', 'finanzas')
            ->assertViewHas('report', fn (array $report): bool => $report['row_id'] === 'fin-1' && ! $report['is_messenger']);
    }

    public function test_dashboard_defaults_to_github_qa_even_when_only_messenger_reports_exist(): void
    {
        $this->fakeRows([
            [
                'id' => 'msg-only',
                'created_at' => '2026-12-06 01:20:00',
                'data' => json_encode([
                    'request_id' => 'messenger:m_only_1',
                    'canal' => 'messenger',
                    'messenger' => [
                        'sender_id' => 'psid_only_1',
                        'message_id' => 'm_only_1',
                        'incoming_message' => 'Hola',
                        'reply_message' => 'Hola, ¿en qué te ayudo?',
                        'status' => 'answered',
                    ],
                ]),
            ],
        ]);

        $this->withoutVite()->get('/dashboard')
            ->assertOk()
            ->assertViewHas('activeSection', 'github-qa')
            ->assertSee('Gestión de Bugs')
            ->assertDontSee('psid_only_1');
    }

    public function test_dashboard_switches_to_github_qa_tab_with_kpis_issues_and_whatsapp_console(): void
    {
        $this->fakeRows([
            ['id' => 'fin-1', 'created_at' => '2026-12-05 00:00:00', 'data' => json_encode(['request_id' => 'R2', 'mes' => 'Diciembre 2026'])],
        ]);

        $response = $this->withoutVite()->get('/dashboard?vista=github-qa')
            ->assertOk()
            ->assertViewHas('activeSection', 'github-qa')
            ->assertViewHas('report', null)
            ->assertSee('Finanzas, Messenger y Gestión de Bugs')
            ->assertSee('AUTOMATIZACIÓN MUSE · GITHUB INTEGRATION')
            ->assertSee('Triaje de Bugs · muse-integration')
            ->assertSee('LuisFer-1609/muse-integration')
            ->assertSee('WhatsApp → GitHub')
            ->assertSee('Webhook / API Activa')
            ->assertSee('Probar Comando WhatsApp')
            ->assertSee('Bugs Abiertos')
            ->assertSee('Bugs Resueltos / Cerrados')
            ->assertSee('Fixes Detectados en Commits')
            ->assertSee('Duplicados Evitados / PRs Revisados')
            ->assertSee('Historial de Fixes Auditados')
            ->assertSee('Estándar')
            ->assertSee('Lenguaje libre')
            ->assertSee('Por diff')
            ->assertSee('Modo caché/offline')
            ->assertSee('https://github.com/LuisFer-1609/muse-integration/issues')
            ->assertSee('Pasos para reproducir')
            ->assertSee('Resultado obtenido')
            ->assertSee('Resultado esperado')
            ->assertSee('BUG DIRECTO:')
            ->assertSee('CERRAR BUG #103')
            ->assertSee('ESTATUS BUGS')
            ->assertDontSee('Historial de reportes financieros')
            ->assertDontSee('Interacciones Messenger · MUSE');

        preg_match('#<script type="application/json" id="github-qa-data">(.*?)</script>#s', $response->getContent(), $matches);
        $payload = json_decode($matches[1] ?? '', true);

        $this->assertIsArray($payload);
        $this->assertSame('LuisFer-1609/muse-integration', $payload['repository']);
        $this->assertSame('https://api.github.com/repos/LuisFer-1609/muse-integration/issues', $payload['issues_api_url']);
        $this->assertSame('https://api.github.com/repos/LuisFer-1609/muse-integration/commits', $payload['commits_api_url']);
        $this->assertSame('https://api.github.com/repos/LuisFer-1609/muse-integration/pulls', $payload['pulls_api_url']);
        $this->assertGreaterThan(0, $payload['summary']['open']);
        $this->assertGreaterThan(0, $payload['summary']['detected_fixes']);
        $this->assertNotEmpty($payload['audited_fixes']);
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
