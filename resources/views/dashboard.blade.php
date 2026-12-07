@php
    $money = fn ($value): string => $value === null ? 'No disponible' : ($value < 0 ? '-' : '').'$'.number_format(abs($value), 2);
    $surface = 'rounded-2xl border border-slate-200/90 bg-white shadow-xs';
    $card = $surface.' p-5 sm:p-6';
    $isMessengerSection = $activeSection === 'mensajes';
    $isGithubQaSection = $activeSection === 'github-qa';
    $isFinancialSection = ! $isMessengerSection && ! $isGithubQaSection;
    $pageTitle = match ($activeSection) {
        'mensajes' => 'Mensajes (Messenger)',
        'github-qa' => 'Gestión de Bugs',
        default => 'Finanzas',
    };
    $cardLabels = [
        'consumo_bbva_8834' => 'Consumo BBVA *8834',
        'pagos_a_bbva' => 'Pagos a BBVA',
        'pagos_a_nu' => 'Pagos a Nu',
        'saldo_pendiente_bbva' => 'Saldo pendiente BBVA',
    ];
    $messengerStatusMeta = [
        'answered' => ['Respondida', 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-200'],
        'escalated' => ['Escalada a humano', 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-200'],
        'muse_error' => ['Error MUSE', 'bg-red-50 text-red-700 ring-1 ring-inset ring-red-200'],
        'delivery_error' => ['Error Messenger', 'bg-red-50 text-red-700 ring-1 ring-inset ring-red-200'],
        'failed' => ['Fallida', 'bg-red-50 text-red-700 ring-1 ring-inset ring-red-200'],
    ];
    $guardrailLabels = [
        'escalated_human_or_sensitive_request' => 'Solicitud de asesor o caso sensible',
        'blocked_unverified_private_data_query' => 'Consulta privada sin verificación',
        'blocked_unverified_data_or_folio' => 'Dato o folio no verificado bloqueado',
        'empty_muse_reply' => 'Respuesta vacía de MUSE',
        'muse_escalated' => 'Escalamiento indicado por MUSE',
        'muse_fallback_used' => 'Respuesta segura de respaldo',
        'reply_truncated' => 'Respuesta ajustada al límite',
    ];
    $reasonLabels = [
        'human_or_sensitive_request' => 'El usuario solicitó asesor humano o reportó un caso sensible',
        'unverified_private_data_requested' => 'Consulta de saldo, folio o estatus privado sin verificación',
        'guardrail_blocked_unverified_claim' => 'Se bloqueó una confirmación o folio no verificado',
        'muse_timeout' => 'Tiempo de espera agotado al consultar MUSE',
        'muse_http_error' => 'Error HTTP al consultar MUSE',
        'messenger_delivery_failed' => 'No se pudo entregar la respuesta vía Messenger',
        'muse_not_configured' => 'Endpoint de MUSE no configurado',
    ];
    $messengerStatus = fn (?string $status): array => $messengerStatusMeta[$status ?? ''] ?? [ucfirst((string) ($status ?: 'Desconocido')), 'bg-slate-100 text-slate-700 ring-1 ring-inset ring-slate-200'];
    $latency = fn (?int $ms): string => $ms === null ? '—' : number_format($ms).' ms';
    $formatDateParts = function (?string $raw): array {
        if (! is_string($raw) || trim($raw) === '') {
            return ['—', '', ''];
        }

        try {
            $dt = \Illuminate\Support\Carbon::parse($raw)->locale('es');

            return [
                $dt->translatedFormat('d M Y'),
                $dt->format('H:i').' UTC',
                $raw,
            ];
        } catch (\Throwable) {
            return [$raw, '', $raw];
        }
    };
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>MUSE · {{ $pageTitle }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/dashboard.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased selection:bg-blue-100 selection:text-blue-900">

<nav class="sticky top-0 z-20 border-b border-slate-200 bg-white/95 backdrop-blur-xs">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 py-3.5 sm:px-6 lg:px-8">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-3 text-slate-900">
            <span class="grid size-9 place-items-center rounded-lg bg-slate-900 text-sm font-semibold tracking-tight text-white">M</span>
            <div class="leading-tight">
                <span class="block text-sm font-semibold text-slate-900">MUSE</span>
                <span class="block text-xs text-slate-500">Finanzas, Messenger y Gestión de Bugs</span>
            </div>
        </a>

        <div class="flex flex-wrap items-center gap-2 text-sm">
            <div class="inline-flex items-center rounded-xl border border-slate-200 bg-slate-100/80 p-1" role="tablist" aria-label="Secciones del panel">
                <a
                    href="{{ route('dashboard') }}"
                    role="tab"
                    aria-selected="{{ $isFinancialSection ? 'true' : 'false' }}"
                    @class([
                        'rounded-lg px-3.5 py-1.5 font-medium transition',
                        'bg-white text-slate-900 shadow-xs' => $isFinancialSection,
                        'text-slate-600 hover:text-slate-900' => ! $isFinancialSection,
                    ])
                >Finanzas</a>
                <a
                    href="{{ route('dashboard', ['vista' => 'mensajes']) }}"
                    role="tab"
                    aria-selected="{{ $isMessengerSection ? 'true' : 'false' }}"
                    @class([
                        'inline-flex items-center gap-2 rounded-lg px-3.5 py-1.5 font-medium transition',
                        'bg-white text-slate-900 shadow-xs' => $isMessengerSection,
                        'text-slate-600 hover:text-slate-900' => ! $isMessengerSection,
                    ])
                >
                    <span>Mensajes (Messenger)</span>
                    <span @class([
                        'rounded-md px-1.5 py-0.5 text-xs font-semibold tabular-nums',
                        'bg-blue-50 text-blue-700' => $isMessengerSection,
                        'bg-slate-200/80 text-slate-700' => ! $isMessengerSection,
                    ])>{{ $messengerSummary['total'] }}</span>
                </a>
                <a
                    href="{{ route('dashboard', ['vista' => 'github-qa']) }}"
                    role="tab"
                    aria-selected="{{ $isGithubQaSection ? 'true' : 'false' }}"
                    @class([
                        'inline-flex items-center gap-2 rounded-lg px-3.5 py-1.5 font-medium transition',
                        'bg-white text-slate-900 shadow-xs' => $isGithubQaSection,
                        'text-slate-600 hover:text-slate-900' => ! $isGithubQaSection,
                    ])
                >
                    <span>Gestión de Bugs</span>
                    <span id="nav-github-qa-badge" @class([
                        'rounded-md px-1.5 py-0.5 text-xs font-semibold tabular-nums',
                        'bg-blue-50 text-blue-700' => $isGithubQaSection,
                        'bg-slate-200/80 text-slate-700' => ! $isGithubQaSection,
                    ])>{{ $githubQa['summary']['open'] }}</span>
                </a>
            </div>

            @if ($isFinancialSection && $report !== null)
                <a href="#historial" class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-900">Historial</a>
                @if ($report['pdf_url'])
                    <a href="{{ $report['pdf_url'] }}" target="_blank" rel="noopener noreferrer" class="rounded-lg bg-slate-900 px-3.5 py-1.5 font-medium text-white transition hover:bg-slate-800">Ver PDF</a>
                @endif
            @endif
        </div>
    </div>
</nav>

<main class="mx-auto max-w-7xl space-y-6 px-4 py-7 sm:px-6 lg:px-8">
@if ($isMessengerSection)
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-500">Integración Facebook Messenger · MUSE</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900 sm:text-3xl">Mensajes e interacciones</h1>
            <p class="mt-1 text-sm text-slate-500">Conversaciones recibidas vía webhook, guardrails aplicados y trazabilidad persistida en <code class="font-mono text-xs text-slate-600">/api/reportes</code>.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3.5 py-2 font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-900">← Volver a Finanzas</a>
        </div>
    </header>

    <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <article class="{{ $card }}">
            <h2 class="text-xs font-medium uppercase tracking-wider text-slate-500">Total mensajes</h2>
            <p class="mt-2 text-2xl font-semibold tabular-nums text-slate-900">{{ $messengerSummary['total'] }}</p>
        </article>
        <article class="{{ $card }}">
            <h2 class="text-xs font-medium uppercase tracking-wider text-slate-500">Respondidas</h2>
            <p class="mt-2 text-2xl font-semibold tabular-nums text-emerald-700">{{ $messengerSummary['answered'] }}</p>
        </article>
        <article class="{{ $card }}">
            <h2 class="text-xs font-medium uppercase tracking-wider text-slate-500">Escaladas a humano</h2>
            <p class="mt-2 text-2xl font-semibold tabular-nums text-amber-700">{{ $messengerSummary['escalated'] }}</p>
        </article>
        <article class="{{ $card }}">
            <h2 class="text-xs font-medium uppercase tracking-wider text-slate-500">Con error</h2>
            <p class="mt-2 text-2xl font-semibold tabular-nums text-red-700">{{ $messengerSummary['errors'] }}</p>
        </article>
    </section>

    @if ($report === null)
        <section class="{{ $card }} py-14 text-center">
            <h2 class="text-base font-semibold text-slate-900">Todavía no hay mensajes de Messenger</h2>
            <p class="mt-1.5 text-sm text-slate-500">Cuando lleguen mensajes desde Facebook Messenger, aparecerán aquí con su respuesta de MUSE, estado, escalamiento y latencias.</p>
            <div class="mt-5">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-slate-800">Volver a Finanzas</a>
            </div>
        </section>
    @else
        @php($messenger = $report['messenger'])
        @php([$statusLabel, $statusClasses] = $messengerStatus($messenger['status'] ?? null))
        @php([$processedDate, $processedTime, $processedRaw] = $formatDateParts($messenger['processed_at'] ?? $report['received_at']))
        @php([$eventDate, $eventTime] = $formatDateParts($messenger['event_timestamp'] ?? null))

        <section class="{{ $card }} space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-4">
                <div class="min-w-0">
                    <p class="text-xs font-medium uppercase tracking-wider text-slate-500">Detalle seleccionado</p>
                    <div class="mt-1 flex flex-wrap items-center gap-2.5">
                        <h2 class="text-lg font-semibold text-slate-900">{{ $messenger['sender_id'] ?? 'Remitente desconocido' }}</h2>
                        <span class="inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium {{ $statusClasses }}">{{ $statusLabel }}</span>
                        @if ($messenger['escalated'] && ($messenger['status'] ?? '') !== 'escalated')
                            <span class="inline-flex items-center whitespace-nowrap rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-800 ring-1 ring-inset ring-amber-200">Escalado a humano</span>
                        @endif
                    </div>
                    <p class="mt-1 truncate font-mono text-xs text-slate-500" title="{{ $report['request_id'] }}">ID: {{ $messenger['message_id'] ?? $report['request_id'] }}</p>
                </div>
                <dl class="flex flex-wrap gap-x-6 gap-y-2 text-xs">
                    <div>
                        <dt class="text-slate-500">Latencia</dt>
                        <dd class="mt-0.5 whitespace-nowrap font-semibold tabular-nums text-slate-900">{{ $latency($messenger['total_latency_ms']) }} <span class="font-normal text-slate-500">(MUSE {{ $latency($messenger['muse_ms']) }} · Envío {{ $latency($messenger['messenger_ms']) }})</span></dd>
                    </div>
                    <div title="{{ $processedRaw }}">
                        <dt class="text-slate-500">Procesado</dt>
                        <dd class="mt-0.5 whitespace-nowrap font-medium tabular-nums text-slate-800">{{ $processedDate }} · {{ $processedTime }}</dd>
                    </div>
                </dl>
            </div>

            <div class="grid gap-5 lg:grid-cols-2">
                <div class="flex flex-col justify-between gap-4 rounded-xl border border-slate-200/80 bg-slate-50/70 p-4">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-sm font-semibold text-slate-900">Mensaje entrante</h3>
                            <span class="rounded-md bg-white px-2 py-0.5 text-xs font-medium text-slate-600 ring-1 ring-inset ring-slate-200">Usuario</span>
                        </div>
                        <p class="mt-3 text-sm leading-relaxed break-words whitespace-pre-wrap text-slate-800">{{ $messenger['incoming_message'] ?? 'Sin contenido registrado.' }}</p>
                    </div>
                    <dl class="grid gap-3 border-t border-slate-200/70 pt-3 text-xs sm:grid-cols-2">
                        <div class="min-w-0">
                            <dt class="text-slate-500">Message ID</dt>
                            <dd class="mt-0.5 truncate font-mono text-slate-700" title="{{ $messenger['message_id'] ?? '' }}">{{ $messenger['message_id'] ?? '—' }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-slate-500">Página receptora</dt>
                            <dd class="mt-0.5 truncate font-mono text-slate-700" title="{{ $messenger['recipient_id'] ?? '' }}">{{ $messenger['recipient_id'] ?? '—' }}</dd>
                        </div>
                    </dl>
                </div>

                <div class="flex flex-col justify-between gap-4 rounded-xl border border-slate-200/80 bg-white p-4">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-sm font-semibold text-slate-900">Respuesta de MUSE</h3>
                            <span class="rounded-md bg-blue-50 px-2 py-0.5 text-xs font-medium text-blue-700 ring-1 ring-inset ring-blue-200">MUSE</span>
                        </div>
                        <p class="mt-3 text-sm leading-relaxed break-words whitespace-pre-wrap text-slate-800">{{ $messenger['reply_message'] ?? 'Sin respuesta registrada.' }}</p>

                        @if ($messenger['error'])
                            <div class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3.5 py-2.5 text-xs leading-relaxed text-red-800">
                                <span class="font-semibold">Error registrado:</span> {{ $messenger['error'] }}
                            </div>
                        @endif
                    </div>

                    <div class="space-y-2 border-t border-slate-100 pt-3 text-xs">
                        <p class="text-slate-500">
                            <span class="font-medium text-slate-700">Escalamiento:</span>
                            {{ $messenger['escalated'] ? ($reasonLabels[$messenger['escalation_reason'] ?? ''] ?? ($messenger['escalation_reason'] ?: 'Canalizado a un agente humano')) : 'No requerido (resuelto por MUSE)' }}
                        </p>
                        @if (! empty($messenger['guardrail_flags']))
                            <div class="flex flex-wrap gap-1.5 pt-1">
                                @foreach ($messenger['guardrail_flags'] as $flag)
                                    <span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700 ring-1 ring-inset ring-slate-200" title="{{ $flag }}">{{ $guardrailLabels[$flag] ?? $flag }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </section>

        <section id="messenger-interacciones" class="{{ $surface }} overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 px-5 py-4 sm:px-6">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Interacciones Messenger · MUSE</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Haz clic en cualquier remitente para ver el detalle completo arriba.</p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[64rem] border-collapse text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50 text-xs font-medium uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="w-36 px-5 py-3">Fecha</th>
                            <th class="w-52 px-4 py-3">Remitente / ID</th>
                            <th class="px-4 py-3">Mensaje entrante</th>
                            <th class="px-4 py-3">Respuesta MUSE</th>
                            <th class="w-44 px-4 py-3 text-right">Latencia</th>
                            <th class="w-44 px-5 py-3 text-right">Estado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($messengerReports as $item)
                            @php($msg = $item['messenger'])
                            @php([$itemStatusLabel, $itemStatusClasses] = $messengerStatus($msg['status'] ?? null))
                            @php($isCurrentMsg = $item['row_id'] === $report['row_id'])
                            @php([$rowDate, $rowTime, $rowRawDate] = $formatDateParts($msg['event_timestamp'] ?? $item['received_at']))
                            <tr @class(['transition hover:bg-slate-50', 'bg-blue-50/50 shadow-[inset_3px_0_0_#2563eb]' => $isCurrentMsg])>
                                <td class="whitespace-nowrap px-5 py-4 align-top tabular-nums" title="{{ $rowRawDate }}">
                                    <div class="font-medium text-slate-800">{{ $rowDate }}</div>
                                    @if ($rowTime)
                                        <div class="mt-0.5 text-xs text-slate-500">{{ $rowTime }}</div>
                                    @endif
                                </td>
                                <td class="max-w-[13rem] px-4 py-4 align-top">
                                    <a href="{{ route('dashboard', ['reporte' => $item['row_id']]) }}" class="block truncate font-semibold text-blue-700 hover:text-blue-800 hover:underline" title="{{ $msg['sender_id'] ?? '' }}">{{ $msg['sender_id'] ?? 'Desconocido' }}</a>
                                    <div class="mt-1 truncate font-mono text-xs text-slate-500" title="{{ $msg['message_id'] ?? $item['request_id'] }}">{{ $msg['message_id'] ?? $item['request_id'] }}</div>
                                </td>
                                <td class="max-w-xs px-4 py-4 align-top leading-relaxed break-words text-slate-800">
                                    {{ \Illuminate\Support\Str::limit($msg['incoming_message'] ?? '—', 140) }}
                                </td>
                                <td class="max-w-sm px-4 py-4 align-top leading-relaxed break-words text-slate-600">
                                    <p>{{ \Illuminate\Support\Str::limit($msg['reply_message'] ?? '—', 160) }}</p>
                                    @if ($msg['error'])
                                        <p class="mt-1.5 rounded-md bg-red-50 px-2 py-1 text-xs text-red-700">{{ \Illuminate\Support\Str::limit($msg['error'], 120) }}</p>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-4 text-right align-top tabular-nums">
                                    <div class="font-medium text-slate-900">{{ $latency($msg['total_latency_ms']) }}</div>
                                    <div class="mt-0.5 text-xs text-slate-500">MUSE {{ $latency($msg['muse_ms']) }} · Envío {{ $latency($msg['messenger_ms']) }}</div>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-right align-top">
                                    <div class="inline-flex flex-col items-end gap-1.5">
                                        <span class="inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium {{ $itemStatusClasses }}">{{ $itemStatusLabel }}</span>
                                        @if ($msg['escalated'] && ($msg['status'] ?? '') !== 'escalated')
                                            <span class="inline-flex items-center whitespace-nowrap rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800 ring-1 ring-inset ring-amber-200">Humano</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
@elseif ($isGithubQaSection)
    @include('partials.github-qa')
@else
    @if ($report === null)
        <section class="{{ $card }} py-16 text-center">
            <div class="mx-auto grid size-12 place-items-center rounded-xl bg-slate-900 text-base font-semibold text-white">M</div>
            <h1 class="mt-4 text-xl font-semibold text-slate-900">MUSE Finanzas</h1>
            <p class="mt-1.5 text-sm text-slate-500">Todavía no hay reportes financieros para mostrar.</p>
            @if ($messengerSummary['total'] > 0)
                <div class="mt-6">
                    <a href="{{ route('dashboard', ['vista' => 'mensajes']) }}" class="inline-flex items-center gap-2 rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-slate-800">
                        <span>Ver mensajes de Messenger</span>
                        <span class="rounded-md bg-white/15 px-1.5 py-0.5 text-xs font-semibold tabular-nums">{{ $messengerSummary['total'] }}</span>
                    </a>
                </div>
            @endif
        </section>
    @else
        <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-medium uppercase tracking-wider text-slate-500">Reporte financiero @if ($report['holder'])· {{ $report['holder'] }}@endif</p>
                <div class="mt-1 flex flex-wrap items-center gap-3">
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900 sm:text-3xl">{{ $report['month_label'] }}</h1>
                    @if ($report['is_superseded'])
                        <span class="inline-flex items-center whitespace-nowrap rounded-full bg-amber-50 px-2.5 py-1 text-xs font-medium text-amber-800 ring-1 ring-inset ring-amber-200">Versión reemplazada</span>
                    @endif
                </div>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                    @foreach (array_filter([$report['period'], $report['currency'], $report['request_id']]) as $chip)
                        <span class="rounded-md bg-white px-2.5 py-1 ring-1 ring-inset ring-slate-200">{{ $chip }}</span>
                    @endforeach
                </div>
            </div>
            @if ($messengerSummary['total'] > 0)
                <a href="{{ route('dashboard', ['vista' => 'mensajes']) }}" class="inline-flex items-center gap-2 self-start rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-900 sm:self-end">
                    <span>Ver mensajes</span>
                    <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-xs font-semibold tabular-nums text-slate-700">{{ $messengerSummary['total'] }}</span>
                </a>
            @endif
        </header>

        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <article class="{{ $card }}">
                <h2 class="text-xs font-medium uppercase tracking-wider text-slate-500">Ingresos</h2>
                <p class="mt-2 truncate text-2xl font-semibold tracking-tight tabular-nums text-slate-900">{{ $money($report['income']) }}</p>
            </article>
            <article class="{{ $card }}">
                <h2 class="text-xs font-medium uppercase tracking-wider text-slate-500">Gastos reales</h2>
                <p class="mt-2 truncate text-2xl font-semibold tracking-tight tabular-nums text-slate-900">{{ $money($report['expenses']) }}</p>
            </article>
            <article class="{{ $card }}">
                <h2 class="text-xs font-medium uppercase tracking-wider text-slate-500">Balance</h2>
                <p class="mt-2 truncate text-2xl font-semibold tracking-tight tabular-nums {{ $report['balance'] < 0 ? 'text-red-700' : ($report['balance'] > 0 ? 'text-emerald-700' : 'text-slate-900') }}">{{ $money($report['balance']) }}</p>
                <p class="mt-1.5 text-xs text-slate-500">Tasa de ahorro: {{ $report['savings_rate'] === null ? 'no calculable' : $report['savings_rate'].'%' }}</p>
            </article>
            <article class="{{ $card }}">
                <h2 class="text-xs font-medium uppercase tracking-wider text-slate-500">Salud financiera</h2>
                <p class="mt-2 text-2xl font-semibold tracking-tight tabular-nums text-slate-900">{{ $report['health'] === null ? 'No calculable' : $report['health'].' / 100' }}</p>
                @if ($report['health'] !== null)
                    @php($score = min(100, max(0, $report['health'])))
                    <div class="mt-3 h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full rounded-full bg-blue-600" style="width: {{ $score }}%"></div>
                    </div>
                @endif
            </article>
        </section>

        <section class="grid gap-5 *:min-w-0 lg:grid-cols-5">
            <article class="{{ $card }} lg:col-span-3">
                <h2 class="text-sm font-semibold text-slate-900">Gasto por semana</h2>
                @if (array_sum($report['weeks']) > 0)
                    <div class="relative mt-5 h-64"><canvas id="weeks-chart" aria-label="Gasto por semana"></canvas></div>
                    <dl class="mt-5 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                        @foreach ($report['weeks'] as $amount)
                            <div class="rounded-xl border border-slate-100 bg-slate-50 px-3.5 py-2.5">
                                <dt class="text-xs text-slate-500">Semana {{ $loop->iteration }}</dt>
                                <dd class="mt-0.5 font-semibold tabular-nums text-slate-900">{{ $money($amount) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @else
                    <p class="mt-5 rounded-xl border border-dashed border-slate-200 px-4 py-10 text-center text-sm text-slate-500">Sin movimientos en este periodo.</p>
                @endif
            </article>

            <article class="{{ $card }} lg:col-span-2">
                <h2 class="text-sm font-semibold text-slate-900">Categorías</h2>
                @if ($report['categories'])
                    <div class="relative mt-5 h-52"><canvas id="categories-chart" aria-label="Gasto por categoría"></canvas></div>
                    <ul class="mt-5 space-y-2.5 text-sm">
                        @foreach ($report['categories'] as $name => $amount)
                            @php($share = $report['expenses'] ? $amount / $report['expenses'] * 100 : null)
                            <li>
                                <div class="flex items-center gap-2.5">
                                    <span class="size-2.5 shrink-0 rounded-full" style="background: {{ $colors[$name] ?? '#64748b' }}"></span>
                                    <span class="flex-1 truncate text-slate-700">{{ $name }}</span>
                                    <span class="font-medium tabular-nums text-slate-900">{{ $money($amount) }}</span>
                                    <span class="w-12 text-right text-xs tabular-nums text-slate-500">{{ $share !== null ? number_format($share, 1).'%' : '' }}</span>
                                </div>
                                @if ($share !== null)
                                    <div class="ml-5 mt-1 h-1 rounded-full bg-slate-100"><div class="h-full rounded-full" style="width: {{ min(100, max(0, $share)) }}%; background: {{ $colors[$name] ?? '#64748b' }}"></div></div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="mt-5 rounded-xl border border-dashed border-slate-200 px-4 py-10 text-center text-sm text-slate-500">Sin movimientos en este periodo.</p>
                @endif
            </article>
        </section>

        <section class="grid gap-5 *:min-w-0 lg:grid-cols-5">
            <article class="{{ $card }} lg:col-span-3">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">Comparativo mensual</h2>
                    <p class="text-xs text-slate-500">Usa la versión más reciente de cada reporte financiero.</p>
                </div>
                <div class="relative mt-5 h-64"><canvas id="months-chart" aria-label="Ingresos y gastos por mes"></canvas></div>
            </article>

            <article class="{{ $card }} lg:col-span-2">
                <h2 class="text-sm font-semibold text-slate-900">Top comercios</h2>
                @php($topMax = max(1, ...array_map(fn ($merchant) => abs($merchant['monto_mxn'] ?? 0), $report['top_merchants'] ?: [['monto_mxn' => 1]])))
                <ol class="mt-5 space-y-3.5 text-sm">
                    @forelse ($report['top_merchants'] as $merchant)
                        <li class="flex items-center gap-3">
                            <span class="grid size-7 shrink-0 place-items-center rounded-lg bg-slate-100 text-xs font-semibold text-slate-600">{{ $loop->iteration }}</span>
                            <div class="min-w-0 flex-1">
                                <div class="flex justify-between gap-3"><span class="truncate text-slate-700">{{ $merchant['comercio'] }}</span><span class="font-medium tabular-nums text-slate-900">{{ $money($merchant['monto_mxn']) }}</span></div>
                                <div class="mt-1.5 h-1 rounded-full bg-slate-100"><div class="h-full rounded-full bg-blue-600" style="width: {{ abs($merchant['monto_mxn'] ?? 0) / $topMax * 100 }}%"></div></div>
                            </div>
                        </li>
                    @empty
                        <li class="rounded-xl border border-dashed border-slate-200 px-4 py-10 text-center text-slate-500">Sin comercios registrados.</li>
                    @endforelse
                </ol>
            </article>
        </section>

        <section class="grid gap-5 *:min-w-0 lg:grid-cols-2">
            <article class="{{ $card }}">
                <h2 class="text-sm font-semibold text-slate-900">Gastos hormiga y pagos</h2>
                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                    <div class="rounded-xl border border-slate-100 bg-slate-50 p-4"><dt class="text-xs text-slate-500">Gastos hormiga</dt><dd class="mt-1.5 text-lg font-semibold tabular-nums text-slate-900">{{ $money($report['small_expenses']) }}</dd></div>
                    <div class="rounded-xl border border-slate-100 bg-slate-50 p-4"><dt class="text-xs text-slate-500">Pagos de tarjeta y transferencias</dt><dd class="mt-1.5 text-lg font-semibold tabular-nums text-slate-900">{{ $money($report['card_payments']) }}</dd></div>
                </dl>
            </article>

            <article class="{{ $card }}">
                <h2 class="text-sm font-semibold text-slate-900">Tarjetas de crédito</h2>
                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                    @forelse ($report['credit_cards'] as $key => $amount)
                        <div class="rounded-xl border border-slate-100 bg-slate-50 p-4"><dt class="text-xs text-slate-500">{{ $cardLabels[$key] ?? ucfirst(str_replace('_', ' ', $key)) }}</dt><dd class="mt-1.5 text-lg font-semibold tabular-nums text-slate-900">{{ $money($amount) }}</dd></div>
                    @empty
                        <p class="rounded-xl border border-dashed border-slate-200 px-4 py-8 text-center text-slate-500 sm:col-span-2">Sin datos de tarjetas.</p>
                    @endforelse
                </dl>
            </article>
        </section>

        <section class="{{ $surface }} overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 px-5 py-4 sm:px-6">
                <h2 class="text-sm font-semibold text-slate-900">
                    Movimientos
                    <span id="movements-count" class="ml-2 rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium tabular-nums text-slate-600">{{ count($report['movements']) }}</span>
                </h2>
                <div class="flex flex-wrap gap-2.5 text-sm">
                    @php($field = 'rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 hover:border-slate-300 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/15')
                    <input id="filter-search" type="search" placeholder="Buscar comercio" aria-label="Buscar comercio" class="{{ $field }} w-48">
                    @foreach (['category' => ['categoria', 'Todas las categorías'], 'card' => ['tarjeta', 'Todas las tarjetas']] as $name => [$key, $all])
                        <select id="filter-{{ $name }}" aria-label="{{ $all }}" class="{{ $field }}">
                            <option value="">{{ $all }}</option>
                            @foreach (collect($report['movements'])->pluck($key)->filter()->unique()->sort() as $option)
                                <option>{{ $option }}</option>
                            @endforeach
                        </select>
                    @endforeach
                </div>
            </div>
            <div class="max-h-[30rem] overflow-auto">
                <table class="w-full min-w-[44rem] border-collapse text-left text-sm">
                    <thead class="sticky top-0 z-10 border-b border-slate-200 bg-slate-50 text-xs font-medium uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3">Fecha</th>
                            <th class="px-4 py-3">Comercio</th>
                            <th class="px-4 py-3">Categoría</th>
                            <th class="px-4 py-3">Tarjeta</th>
                            <th class="px-5 py-3 text-right">Monto</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($report['movements'] as $movement)
                            @php($categoryColor = $colors[$movement['categoria'] ?? ''] ?? '#64748b')
                            <tr data-movement data-merchant="{{ $movement['comercio'] ?? '' }}" data-category="{{ $movement['categoria'] ?? '' }}" data-card="{{ $movement['tarjeta'] ?? '' }}" class="transition hover:bg-slate-50">
                                <td class="whitespace-nowrap px-5 py-3 tabular-nums text-slate-500">{{ $movement['fecha'] ?? '' }}</td>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ $movement['comercio'] ?? '' }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                        <span class="size-1.5 rounded-full" style="background: {{ $categoryColor }}"></span>{{ $movement['categoria'] ?? '' }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ $movement['tarjeta'] ?? '' }}</td>
                                <td @class(['whitespace-nowrap px-5 py-3 text-right font-medium tabular-nums', 'text-red-700' => ($movement['monto_mxn'] ?? 0) < 0, 'text-emerald-700' => ($movement['monto_mxn'] ?? 0) > 0, 'text-slate-900' => ($movement['monto_mxn'] ?? 0) == 0])>{{ $money($movement['monto_mxn'] ?? null) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-10 text-center text-slate-500">Sin movimientos en este periodo.</td></tr>
                        @endforelse
                        <tr id="movements-empty" hidden><td colspan="5" class="px-5 py-10 text-center text-slate-500">Ningún movimiento coincide con los filtros.</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        @if ($report['note'])
            <aside class="rounded-2xl border border-slate-200 bg-white px-5 py-4 text-sm leading-relaxed text-slate-700 shadow-xs">
                <p><span class="font-semibold text-slate-900">Nota:</span> {{ $report['note'] }}</p>
            </aside>
        @endif

        <section id="historial" class="{{ $surface }} scroll-mt-20 overflow-hidden">
            <div class="border-b border-slate-200 px-5 py-4 sm:px-6">
                <h2 class="text-base font-semibold text-slate-900">Historial de reportes financieros</h2>
                <p class="mt-0.5 text-xs text-slate-500">Versiones recibidas y vigentes por periodo.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[46rem] border-collapse text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50 text-xs font-medium uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="w-36 px-5 py-3">Recibido</th>
                            <th class="px-4 py-3">Mes</th>
                            <th class="w-60 px-4 py-3">ID</th>
                            <th class="w-32 px-4 py-3 text-right">Gastos</th>
                            <th class="w-24 px-4 py-3 text-right">Salud</th>
                            <th class="w-44 px-5 py-3 text-right">Estado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($history as $item)
                            @php($isCurrent = $item['row_id'] === $report['row_id'])
                            @php([$histDate, $histTime, $histRaw] = $formatDateParts($item['received_at']))
                            <tr @class(['transition hover:bg-slate-50', 'bg-blue-50/50 shadow-[inset_3px_0_0_#2563eb]' => $isCurrent])>
                                <td class="whitespace-nowrap px-5 py-3.5 tabular-nums" title="{{ $histRaw }}">
                                    <div class="font-medium text-slate-800">{{ $histDate }}</div>
                                    @if ($histTime)
                                        <div class="text-xs text-slate-500">{{ $histTime }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5">
                                    <a href="{{ route('dashboard', ['reporte' => $item['row_id']]) }}" class="font-semibold text-blue-700 hover:text-blue-800 hover:underline">{{ $item['month_label'] }}</a>
                                </td>
                                <td class="max-w-[15rem] truncate px-4 py-3.5 font-mono text-xs text-slate-500" title="{{ $item['request_id'] }}">{{ $item['request_id'] }}</td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-right tabular-nums text-slate-800">{{ $money($item['expenses']) }}</td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-right tabular-nums text-slate-800">{{ $item['health'] ?? '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-right">
                                    <span class="inline-flex items-center justify-end gap-1.5">
                                        <span @class([
                                            'inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset',
                                            'bg-amber-50 text-amber-800 ring-amber-200' => $item['is_superseded'],
                                            'bg-emerald-50 text-emerald-700 ring-emerald-200' => ! $item['is_superseded'],
                                        ])>{{ $item['is_superseded'] ? 'Reemplazada' : 'Vigente' }}</span>
                                        @if ($isCurrent)
                                            <span class="inline-flex items-center whitespace-nowrap rounded-full bg-slate-900 px-2 py-0.5 text-xs font-medium text-white">Viendo</span>
                                        @endif
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        @if ($charts !== null)
            <script type="application/json" id="chart-data">{!! Illuminate\Support\Js::encode($charts) !!}</script>
        @endif
    @endif
@endif
</main>
</body>
</html>
