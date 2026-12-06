<?php

namespace App;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ReportNormalizer
{
    /**
     * Turns raw `reportes` rows into reports with a consistent shape, oldest first.
     * Rows without a `request_id` (webhook tests) are left out.
     *
     * @param  iterable<object{id: string, data: ?string, created_at: ?string}>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    public static function normalize(iterable $rows): Collection
    {
        $reports = collect($rows)
            ->map(fn (object $row): ?array => self::report($row))
            ->filter()
            ->sortBy([['received_at', 'asc'], ['updated_at', 'asc']])
            ->values();

        $currentRows = $reports
            ->groupBy('request_id')
            ->map(fn (Collection $versions): string => $versions->sortBy([['updated_at', 'asc'], ['received_at', 'asc']])->last()['row_id'])
            ->flip();

        return $reports->map(fn (array $report): array => [...$report, 'is_superseded' => ! $currentRows->has($report['row_id'])]);
    }

    /**
     * One entry per calendar month between the first and last report.
     * Months without a report keep `report` as null, which is not the same as zero.
     *
     * @param  Collection<int, array<string, mixed>>  $reports
     * @return Collection<int, array{month: string, label: string, report: ?array<string, mixed>}>
     */
    public static function months(Collection $reports): Collection
    {
        $byMonth = $reports
            ->reject(fn (array $report): bool => $report['is_superseded'] || $report['month'] === null)
            ->sortBy('updated_at')
            ->keyBy('month');

        if ($byMonth->isEmpty()) {
            return collect();
        }

        $months = collect();
        $last = Carbon::parse($byMonth->keys()->max().'-01');

        for ($month = Carbon::parse($byMonth->keys()->min().'-01'); $month->lte($last); $month->addMonth()) {
            $months->push([
                'month' => $month->format('Y-m'),
                'label' => ucfirst($month->locale('es')->translatedFormat('M Y')),
                'report' => $byMonth->get($month->format('Y-m')),
            ]);
        }

        return $months;
    }

    /**
     * @return ?array<string, mixed>
     */
    private static function report(object $row): ?array
    {
        $data = json_decode((string) $row->data, true);

        if (is_string($data)) {
            $data = json_decode($data, true);
        }

        if (! is_array($data) || empty($data['request_id'])) {
            return null;
        }

        $weeks = (array) ($data['por_semana'] ?? []);
        ksort($weeks, SORT_NATURAL);

        $categories = (array) ($data['categorias'] ?? []);
        arsort($categories);

        $url = (string) ($data['pdf_url'] ?? '');
        $reportDate = (string) ($data['fecha_reporte'] ?? '');

        return [
            'row_id' => (string) $row->id,
            'received_at' => (string) $row->created_at,
            'updated_at' => strtotime((string) ($data['updated_at'] ?? $row->created_at)) ?: 0,
            'request_id' => (string) $data['request_id'],
            'month' => preg_match('/^\d{4}-\d{2}/', $reportDate) ? substr($reportDate, 0, 7) : null,
            'month_label' => $data['mes'] ?? 'Sin mes',
            'holder' => $data['titular'] ?? null,
            'period' => $data['periodo'] ?? null,
            'currency' => $data['moneda'] ?? 'MXN',
            'income' => $data['ingresos'] ?? null,
            'expenses' => $data['gastos_reales'] ?? null,
            'balance' => $data['balance'] ?? null,
            'small_expenses' => $data['gastos_hormiga'] ?? null,
            'card_payments' => $data['pagos_tarjeta_transferencias'] ?? null,
            'savings_rate' => $data['tasa_ahorro_pct'] ?? null,
            'health' => $data['salud_financiera_100'] ?? null,
            'categories' => $categories,
            'weeks' => array_values($weeks),
            'movements' => array_values((array) ($data['movimientos'] ?? [])),
            'top_merchants' => array_values((array) ($data['top_comercios'] ?? [])),
            'credit_cards' => (array) ($data['tarjetas_credito'] ?? []),
            'pdf_url' => str_starts_with($url, 'https://') ? $url : null,
            'note' => $data['nota'] ?? null,
        ];
    }
}
