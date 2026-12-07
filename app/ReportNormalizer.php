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
     * One entry per calendar month between the first and last financial report.
     * Months without a report keep `report` as null, which is not the same as zero.
     *
     * @param  Collection<int, array<string, mixed>>  $reports
     * @return Collection<int, array{month: string, label: string, report: ?array<string, mixed>}>
     */
    public static function months(Collection $reports): Collection
    {
        $byMonth = $reports
            ->reject(fn (array $report): bool => $report['is_superseded'] || $report['month'] === null || ($report['is_messenger'] ?? false))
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
        $messenger = self::normalizeMessenger($data, (string) $row->created_at);
        $isMessenger = $messenger !== null;

        return [
            'row_id' => (string) $row->id,
            'received_at' => (string) $row->created_at,
            'updated_at' => strtotime((string) ($data['updated_at'] ?? $row->created_at)) ?: 0,
            'request_id' => (string) $data['request_id'],
            'channel' => $isMessenger ? 'messenger' : 'financial',
            'is_messenger' => $isMessenger,
            'messenger' => $messenger,
            'month' => preg_match('/^\d{4}-\d{2}/', $reportDate) ? substr($reportDate, 0, 7) : null,
            'month_label' => $data['mes'] ?? ($isMessenger ? 'Messenger · MUSE' : 'Sin mes'),
            'holder' => $data['titular'] ?? ($messenger['sender_id'] ?? null),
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
            'note' => self::stringOrNull($data['nota'] ?? null),
        ];
    }

    /**
     * Normalizes Messenger + MUSE metadata when present in the report payload.
     *
     * @param  array<string, mixed>  $data
     * @return ?array<string, mixed>
     */
    private static function normalizeMessenger(array $data, string $receivedAt): ?array
    {
        $raw = is_array($data['messenger'] ?? null) ? $data['messenger'] : null;
        $channel = strtolower((string) ($data['canal'] ?? $data['channel'] ?? ''));

        if ($raw === null && $channel !== 'messenger') {
            return null;
        }

        $source = $raw ?? [];

        $status = self::stringOrNull($source['status'] ?? $data['estado'] ?? $data['status'] ?? null) ?? 'answered';
        $escalated = (bool) ($source['escalated'] ?? $data['escalated'] ?? $data['escalado'] ?? ($status === 'escalated'));
        $rawFlags = $source['guardrail_flags'] ?? $data['guardrail_flags'] ?? [];
        $flags = is_array($rawFlags)
            ? array_values(array_filter(array_map(fn (mixed $flag): string => is_scalar($flag) ? trim((string) $flag) : '', $rawFlags)))
            : [];

        $museMs = self::intOrNull($source['muse_ms'] ?? $source['muse_latency_ms'] ?? $data['muse_ms'] ?? $data['muse_latency_ms'] ?? null);
        $messengerMs = self::intOrNull($source['messenger_ms'] ?? $source['delivery_latency_ms'] ?? $data['messenger_ms'] ?? $data['delivery_latency_ms'] ?? null);
        $totalLatencyMs = self::intOrNull($source['total_latency_ms'] ?? $data['latencia_ms'] ?? $data['latency_ms'] ?? null);

        if ($totalLatencyMs === null && ($museMs !== null || $messengerMs !== null)) {
            $totalLatencyMs = ($museMs ?? 0) + ($messengerMs ?? 0);
        }

        return [
            'channel' => 'messenger',
            'sender_id' => self::stringOrNull($source['sender_id'] ?? $data['sender_id'] ?? $data['remitente'] ?? null),
            'recipient_id' => self::stringOrNull($source['recipient_id'] ?? $data['recipient_id'] ?? null),
            'message_id' => self::stringOrNull($source['message_id'] ?? $data['message_id'] ?? null),
            'incoming_message' => self::stringOrNull($source['incoming_message'] ?? $data['mensaje_entrante'] ?? null),
            'reply_message' => self::stringOrNull($source['reply_message'] ?? $data['respuesta'] ?? null),
            'reply_message_id' => self::stringOrNull($source['reply_message_id'] ?? $data['reply_message_id'] ?? null),
            'status' => $status,
            'escalated' => $escalated,
            'escalation_reason' => self::stringOrNull($source['escalation_reason'] ?? $data['escalation_reason'] ?? null),
            'guardrail_flags' => $flags,
            'muse_status' => self::stringOrNull($source['muse_status'] ?? $data['muse_status'] ?? null),
            'muse_ms' => $museMs,
            'muse_latency_ms' => $museMs,
            'delivery_status' => self::stringOrNull($source['delivery_status'] ?? $data['delivery_status'] ?? null),
            'messenger_ms' => $messengerMs,
            'delivery_latency_ms' => $messengerMs,
            'total_latency_ms' => $totalLatencyMs,
            'error' => self::stringOrNull($source['error'] ?? $data['error'] ?? null),
            'event_timestamp' => self::stringOrNull($source['event_timestamp'] ?? $data['timestamp'] ?? $receivedAt),
            'processed_at' => self::stringOrNull($source['processed_at'] ?? $data['updated_at'] ?? $receivedAt),
        ];
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        if ($trimmed === '') {
            return null;
        }

        return self::repairUtf8Mojibake($trimmed);
    }

    /**
     * Repairs common double-encoded UTF-8 mojibake (e.g. `atenciÃ³n` -> `atención`)
     * produced by legacy ANSI/Windows-1252 HTTP clients without altering valid UTF-8 text.
     */
    private static function repairUtf8Mojibake(string $text): string
    {
        if (! preg_match('/(?:Ã[\x80-\xBF]|Â[\x80-\xBF]|â[\x80-\xBF]{2})/u', $text)) {
            return $text;
        }

        $repaired = mb_convert_encoding($text, 'ISO-8859-1', 'UTF-8');

        return is_string($repaired) && mb_check_encoding($repaired, 'UTF-8')
            ? $repaired
            : $text;
    }

    private static function intOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
