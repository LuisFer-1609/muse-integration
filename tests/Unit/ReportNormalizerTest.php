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

    /**
     * @param  array<string, mixed>  $data
     */
    private function row(string $id, array $data, string $createdAt = '2026-12-01 00:00:00'): object
    {
        return (object) ['id' => $id, 'data' => json_encode($data), 'created_at' => $createdAt];
    }
}
