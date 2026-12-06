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
