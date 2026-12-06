@php
    $money = fn ($value): string => $value === null ? 'No disponible' : ($value < 0 ? '-' : '').'$'.number_format(abs($value), 2);
    $card = 'relative overflow-hidden rounded-3xl border border-white/[0.07] bg-linear-to-b from-white/[0.055] to-white/[0.02] p-6 shadow-[0_20px_60px_-25px_rgba(0,0,0,0.8)] backdrop-blur-xl sm:p-7';
    $cardLabels = ['consumo_bbva_8834' => 'Consumo BBVA *8834', 'pagos_a_bbva' => 'Pagos a BBVA', 'pagos_a_nu' => 'Pagos a Nu', 'saldo_pendiente_bbva' => 'Saldo pendiente BBVA'];
    $tones = [
        'sky' => 'bg-sky-400/10 text-sky-300 ring-sky-400/25',
        'rose' => 'bg-rose-400/10 text-rose-300 ring-rose-400/25',
        'emerald' => 'bg-emerald-400/10 text-emerald-300 ring-emerald-400/25',
        'violet' => 'bg-violet-400/10 text-violet-300 ring-violet-400/25',
        'amber' => 'bg-amber-400/10 text-amber-300 ring-amber-400/25',
        'fuchsia' => 'bg-fuchsia-400/10 text-fuchsia-300 ring-fuchsia-400/25',
        'indigo' => 'bg-indigo-400/10 text-indigo-300 ring-indigo-400/25',
        'slate' => 'bg-white/5 text-slate-300 ring-white/10',
    ];
    $icons = [
        'up' => 'M2.25 18 9 11.25l4.306 4.306a11.95 11.95 0 0 1 5.814-5.518l2.74-1.22m0 0-5.94-2.281m5.94 2.28-2.28 5.941',
        'down' => 'M2.25 6 9 12.75l4.286-4.286a11.948 11.948 0 0 1 4.306 6.43l.776 2.898m0 0 3.182-5.511m-3.182 5.51-5.511-3.181',
        'wallet' => 'M21 12a2.25 2.25 0 0 0-2.25-2.25H15a3 3 0 1 1-6 0H5.25A2.25 2.25 0 0 0 3 12m18 0v6a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 18v-6m18 0V9M3 12V9m18 0a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 9m18 0V6a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 6v3',
        'heart' => 'M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z',
        'chart' => 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z',
        'pie' => 'M10.5 6a7.5 7.5 0 1 0 7.5 7.5h-7.5V6Z M13.5 10.5H21A7.5 7.5 0 0 0 13.5 3v7.5Z',
        'calendar' => 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5',
        'store' => 'M13.5 21v-7.5a.75.75 0 0 1 .75-.75h3a.75.75 0 0 1 .75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349M3.75 21V9.349m0 0a3.001 3.001 0 0 0 3.75-.615A2.993 2.993 0 0 0 9.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 0 0 2.25 1.016c.896 0 1.7-.393 2.25-1.015a3.001 3.001 0 0 0 3.75.614m-16.5 0a3.004 3.004 0 0 1-.621-4.72l1.189-1.19A1.5 1.5 0 0 1 5.378 3h13.243a1.5 1.5 0 0 1 1.06.44l1.19 1.189a3 3 0 0 1-.621 4.72',
        'bug' => 'M12 12.75c1.148 0 2.278.08 3.383.237 1.037.146 1.866.966 1.866 2.013 0 3.728-2.35 6.75-5.25 6.75S6.75 18.728 6.75 15c0-1.046.83-1.867 1.866-2.013A24.204 24.204 0 0 1 12 12.75Zm0 0c2.883 0 5.647.508 8.207 1.44a23.91 23.91 0 0 1-1.152 6.06M12 12.75c-2.883 0-5.647.508-8.208 1.44.125 2.104.52 4.136 1.153 6.06M12 12.75a2.25 2.25 0 0 0 2.248-2.354M12 12.75a2.25 2.25 0 0 1-2.248-2.354M12 8.25c.995 0 1.971-.08 2.922-.236.403-.066.74-.358.795-.762a3.778 3.778 0 0 0-.399-2.25M12 8.25c-.995 0-1.97-.08-2.922-.236-.402-.066-.74-.358-.795-.762a3.734 3.734 0 0 1 .4-2.253M12 8.25a2.25 2.25 0 0 0-2.248 2.146M12 8.25a2.25 2.25 0 0 1 2.248 2.146M8.683 5a6.032 6.032 0 0 1-1.155-1.002c.07-.63.27-1.222.574-1.747m.581 2.749A3.75 3.75 0 0 1 15.318 5m0 0c.427-.283.815-.62 1.155-.999a4.471 4.471 0 0 0-.575-1.752M4.921 6a24.048 24.048 0 0 0-.392 3.314c1.668.546 3.416.914 5.223 1.082M19.08 6c.205 1.08.337 2.187.392 3.314a23.882 23.882 0 0 1-5.223 1.082',
        'card' => 'M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z',
        'list' => 'M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.007v.008H3.75V6.75Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0ZM3.75 12h.007v.008H3.75V12Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm-.375 5.25h.007v.008H3.75v-.008Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z',
        'clock' => 'M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
        'info' => 'm11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z',
        'doc' => 'M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z',
        'search' => 'm21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z',
    ];
    $icon = fn (string $name, string $size = 'size-5'): string => '<svg class="'.$size.'" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="'.$icons[$name].'"/></svg>';
    $badge = fn (string $name, string $tone): string => '<span class="grid size-10 shrink-0 place-items-center rounded-2xl ring-1 '.$tones[$tone].'">'.$icon($name).'</span>';
    $heading = fn (string $title, string $name, string $tone, ?string $subtitle = null): string => '<div class="flex items-center gap-3">'.$badge($name, $tone).'<div><h2 class="text-base font-semibold tracking-tight text-white">'.e($title).'</h2>'.($subtitle ? '<p class="text-xs text-slate-400">'.e($subtitle).'</p>' : '').'</div></div>';
    $delay = fn (int $step): string => 'animation-delay: '.($step * 70).'ms';
@endphp
<!DOCTYPE html>
<html lang="es" class="scheme-dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>MUSE Finanzas</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/dashboard.js'])
</head>
<body class="min-h-screen bg-[#05070c] font-sans text-slate-200 antialiased selection:bg-indigo-500/40">
<div aria-hidden="true" class="pointer-events-none fixed inset-0 overflow-hidden">
    <div class="absolute -left-40 -top-40 size-[36rem] rounded-full bg-indigo-600/25 blur-[140px]"></div>
    <div class="absolute -right-32 top-1/4 size-[30rem] rounded-full bg-sky-500/15 blur-[140px]"></div>
    <div class="absolute -bottom-48 left-1/3 size-[34rem] rounded-full bg-fuchsia-600/15 blur-[150px]"></div>
    <div class="absolute inset-0 bg-[radial-gradient(rgba(255,255,255,0.05)_1px,transparent_1px)] [background-size:28px_28px] [mask-image:radial-gradient(ellipse_at_top,black,transparent_75%)]"></div>
</div>

<main class="relative mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-8 sm:py-14">
@if ($report === null)
    <section class="{{ $card }} animate-rise py-16 text-center">
        <div class="mx-auto grid size-14 place-items-center rounded-2xl bg-linear-to-br from-indigo-500 to-fuchsia-500 text-xl font-bold text-white shadow-lg shadow-indigo-500/30">M</div>
        <h1 class="mt-5 text-2xl font-semibold text-white">MUSE Finanzas</h1>
        <p class="mt-2 text-slate-400">Todavía no hay reportes para mostrar.</p>
    </section>
@else
    <header class="animate-rise flex flex-wrap items-end justify-between gap-6">
        <div class="flex items-start gap-4">
            <div class="grid size-14 shrink-0 place-items-center rounded-2xl bg-linear-to-br from-indigo-500 via-violet-500 to-fuchsia-500 text-xl font-bold text-white shadow-lg shadow-indigo-500/30 ring-1 ring-white/20">M</div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-indigo-300/80">MUSE Finanzas · {{ $report['holder'] }}</p>
                <h1 class="mt-1 bg-linear-to-r from-white via-indigo-100 to-sky-300 bg-clip-text text-4xl font-semibold tracking-tight text-transparent sm:text-5xl">{{ $report['month_label'] }}</h1>
                <div class="mt-3 flex flex-wrap gap-2 text-xs">
                    @foreach (array_filter([$report['period'], $report['currency'], $report['request_id']]) as $chip)
                        <span class="rounded-full border border-white/10 bg-white/[0.04] px-3 py-1 text-slate-300">{{ $chip }}</span>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="flex flex-wrap gap-3 text-sm">
            @if ($report['is_superseded'])
                <span class="inline-flex items-center gap-2 rounded-xl bg-amber-400/10 px-4 py-2.5 text-amber-300 ring-1 ring-amber-400/25">⚠ Versión reemplazada</span>
            @endif
            <a href="#historial" class="inline-flex items-center gap-2 rounded-xl border border-white/10 bg-white/[0.04] px-4 py-2.5 font-medium text-slate-200 transition hover:border-white/20 hover:bg-white/[0.08]">{!! $icon('clock', 'size-4') !!} Historial</a>
            @if ($report['pdf_url'])
                <a href="{{ $report['pdf_url'] }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 rounded-xl bg-linear-to-r from-indigo-500 to-sky-500 px-4 py-2.5 font-semibold text-white shadow-lg shadow-indigo-500/25 transition hover:brightness-110">{!! $icon('doc', 'size-4') !!} Ver PDF</a>
            @endif
        </div>
    </header>

    <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 lg:gap-6">
        @foreach ([
            ['Ingresos', $money($report['income']), 'text-white', null, 'up', 'sky', 'from-sky-400 to-indigo-500'],
            ['Gastos reales', $money($report['expenses']), 'text-white', null, 'down', 'rose', 'from-rose-400 to-orange-400'],
            ['Balance', $money($report['balance']), $report['balance'] < 0 ? 'text-rose-400' : ($report['balance'] > 0 ? 'text-emerald-400' : 'text-white'), 'Tasa de ahorro: '.($report['savings_rate'] === null ? 'no calculable' : $report['savings_rate'].'%'), 'wallet', 'emerald', 'from-emerald-400 to-teal-400'],
            ['Salud financiera', $report['health'] === null ? 'No calculable' : $report['health'].' / 100', 'text-white', null, 'heart', 'violet', 'from-violet-400 to-fuchsia-500'],
        ] as [$title, $value, $color, $detail, $iconName, $tone, $accent])
            <article class="{{ $card }} group animate-rise transition duration-300 hover:-translate-y-1 hover:border-white/15" style="{{ $delay($loop->iteration) }}">
                <div class="absolute inset-x-6 top-0 h-px bg-linear-to-r {{ $accent }} opacity-70"></div>
                <div class="absolute -right-10 -top-10 size-32 rounded-full bg-linear-to-br {{ $accent }} opacity-10 blur-2xl transition group-hover:opacity-25"></div>
                <div class="relative flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <h2 class="text-sm font-medium text-slate-400">{{ $title }}</h2>
                        <p class="mt-3 truncate text-3xl font-semibold tracking-tight tabular-nums {{ $color }}">{{ $value }}</p>
                        @if ($detail)
                            <p class="mt-2 text-xs text-slate-400">{{ $detail }}</p>
                        @endif
                    </div>
                    @if ($title === 'Salud financiera' && $report['health'] !== null)
                        @php($score = min(100, max(0, $report['health'])))
                        <div class="relative grid size-16 shrink-0 place-items-center rounded-full" style="background: conic-gradient(#a78bfa 0deg, #e879f9 {{ $score * 3.6 }}deg, rgba(255,255,255,0.08) {{ $score * 3.6 }}deg)">
                            <div class="grid size-12 place-items-center rounded-full bg-[#0c0e16] text-violet-300">{!! $icon('heart', 'size-5') !!}</div>
                        </div>
                    @else
                        {!! $badge($iconName, $tone) !!}
                    @endif
                </div>
            </article>
        @endforeach
    </section>

    <section class="grid gap-6 *:min-w-0 lg:grid-cols-5">
        <article class="{{ $card }} animate-rise lg:col-span-3" style="{{ $delay(5) }}">
            {!! $heading('Gasto por semana', 'chart', 'sky') !!}
            @if (array_sum($report['weeks']) > 0)
                <div class="relative mt-6 h-72"><canvas id="weeks-chart" aria-label="Gasto por semana"></canvas></div>
                <dl class="mt-6 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                    @foreach ($report['weeks'] as $amount)
                        <div class="rounded-2xl border border-white/5 bg-white/[0.03] px-4 py-3">
                            <dt class="text-xs text-slate-400">Semana {{ $loop->iteration }}</dt>
                            <dd class="mt-1 font-semibold tabular-nums text-white">{{ $money($amount) }}</dd>
                        </div>
                    @endforeach
                </dl>
            @else
                <p class="mt-6 rounded-2xl border border-dashed border-white/10 px-4 py-10 text-center text-sm text-slate-400">Sin movimientos en este periodo.</p>
            @endif
        </article>
        <article class="{{ $card }} animate-rise lg:col-span-2" style="{{ $delay(6) }}">
            {!! $heading('Categorías', 'pie', 'fuchsia') !!}
            @if ($report['categories'])
                <div class="relative mt-6 h-56"><canvas id="categories-chart" aria-label="Gasto por categoría"></canvas></div>
                <ul class="mt-6 space-y-3 text-sm">
                    @foreach ($report['categories'] as $name => $amount)
                        @php($share = $report['expenses'] ? $amount / $report['expenses'] * 100 : null)
                        <li>
                            <div class="flex items-center gap-3">
                                <span class="size-2.5 rounded-full ring-4 ring-white/[0.03]" style="background: {{ $colors[$name] ?? '#8b93a7' }}"></span>
                                <span class="flex-1 text-slate-200">{{ $name }}</span>
                                <span class="tabular-nums text-white">{{ $money($amount) }}</span>
                                <span class="w-14 text-right tabular-nums text-slate-400">{{ $share !== null ? number_format($share, 1).'%' : '' }}</span>
                            </div>
                            @if ($share !== null)
                                <div class="ml-5 mt-1.5 h-1 rounded-full bg-white/[0.06]"><div class="h-full rounded-full" style="width: {{ min(100, max(0, $share)) }}%; background: {{ $colors[$name] ?? '#8b93a7' }}"></div></div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="mt-6 rounded-2xl border border-dashed border-white/10 px-4 py-10 text-center text-sm text-slate-400">Sin movimientos en este periodo.</p>
            @endif
        </article>
    </section>

    <section class="grid gap-6 *:min-w-0 lg:grid-cols-5">
        <article class="{{ $card }} animate-rise lg:col-span-3" style="{{ $delay(7) }}">
            {!! $heading('Comparativo mensual', 'calendar', 'indigo', 'Usa la versión más reciente de cada reporte.') !!}
            <div class="relative mt-6 h-72"><canvas id="months-chart" aria-label="Ingresos y gastos por mes"></canvas></div>
        </article>
        <article class="{{ $card }} animate-rise lg:col-span-2" style="{{ $delay(8) }}">
            {!! $heading('Top comercios', 'store', 'amber') !!}
            @php($topMax = max(1, ...array_map(fn ($merchant) => abs($merchant['monto_mxn'] ?? 0), $report['top_merchants'] ?: [['monto_mxn' => 1]])))
            <ol class="mt-6 space-y-4 text-sm">
                @forelse ($report['top_merchants'] as $merchant)
                    <li class="flex items-center gap-4">
                        <span class="grid size-8 shrink-0 place-items-center rounded-xl bg-white/[0.05] text-xs font-semibold text-slate-300 ring-1 ring-white/10">{{ $loop->iteration }}</span>
                        <div class="min-w-0 flex-1">
                            <div class="flex justify-between gap-4"><span class="truncate text-slate-200">{{ $merchant['comercio'] }}</span><span class="tabular-nums text-white">{{ $money($merchant['monto_mxn']) }}</span></div>
                            <div class="mt-1.5 h-1 rounded-full bg-white/[0.06]"><div class="h-full rounded-full bg-linear-to-r from-amber-400 to-orange-500" style="width: {{ abs($merchant['monto_mxn'] ?? 0) / $topMax * 100 }}%"></div></div>
                        </div>
                    </li>
                @empty
                    <li class="rounded-2xl border border-dashed border-white/10 px-4 py-10 text-center text-slate-400">Sin comercios registrados.</li>
                @endforelse
            </ol>
        </article>
    </section>

    <section class="grid gap-6 *:min-w-0 lg:grid-cols-2">
        <article class="{{ $card }} animate-rise" style="{{ $delay(9) }}">
            {!! $heading('Gastos hormiga y pagos', 'bug', 'emerald') !!}
            <dl class="mt-6 grid gap-3 text-sm sm:grid-cols-2">
                <div class="rounded-2xl border border-white/5 bg-white/[0.03] p-4"><dt class="text-slate-400">Gastos hormiga</dt><dd class="mt-2 text-xl font-semibold tabular-nums text-white">{{ $money($report['small_expenses']) }}</dd></div>
                <div class="rounded-2xl border border-white/5 bg-white/[0.03] p-4"><dt class="text-slate-400">Pagos de tarjeta y transferencias</dt><dd class="mt-2 text-xl font-semibold tabular-nums text-white">{{ $money($report['card_payments']) }}</dd></div>
            </dl>
        </article>
        <article class="{{ $card }} animate-rise" style="{{ $delay(10) }}">
            {!! $heading('Tarjetas de crédito', 'card', 'sky') !!}
            <dl class="mt-6 grid gap-3 text-sm sm:grid-cols-2">
                @forelse ($report['credit_cards'] as $key => $amount)
                    <div class="rounded-2xl border border-white/5 bg-white/[0.03] p-4"><dt class="text-slate-400">{{ $cardLabels[$key] ?? ucfirst(str_replace('_', ' ', $key)) }}</dt><dd class="mt-2 text-xl font-semibold tabular-nums text-white">{{ $money($amount) }}</dd></div>
                @empty
                    <p class="rounded-2xl border border-dashed border-white/10 px-4 py-10 text-center text-slate-400 sm:col-span-2">Sin datos de tarjetas.</p>
                @endforelse
            </dl>
        </article>
    </section>

    <section class="{{ $card }} animate-rise" style="{{ $delay(11) }}">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                {!! $badge('list', 'violet') !!}
                <h2 class="text-base font-semibold tracking-tight text-white">Movimientos <span id="movements-count" class="ml-2 rounded-full bg-white/[0.06] px-2.5 py-0.5 text-xs font-medium text-slate-300">{{ count($report['movements']) }}</span></h2>
            </div>
            <div class="flex flex-wrap gap-3 text-sm">
                @php($field = 'rounded-xl border border-white/10 bg-black/30 px-3.5 py-2.5 text-slate-200 outline-none transition placeholder:text-slate-500 hover:border-white/20 focus:border-indigo-400/60 focus:ring-4 focus:ring-indigo-500/15')
                <label class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-3 grid place-items-center text-slate-500">{!! $icon('search', 'size-4') !!}</span>
                    <input id="filter-search" type="search" placeholder="Buscar comercio" aria-label="Buscar comercio" class="{{ $field }} pl-9">
                </label>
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
        <div class="mt-6 max-h-[32rem] overflow-auto rounded-2xl border border-white/5 [scrollbar-color:rgba(255,255,255,0.15)_transparent]">
            <table class="w-full min-w-[40rem] text-left text-sm">
                <thead class="sticky top-0 z-10 bg-[#0f121b]/95 text-xs uppercase tracking-wider text-slate-400 backdrop-blur">
                    <tr><th class="px-5 py-3.5 font-medium">Fecha</th><th class="font-medium">Comercio</th><th class="font-medium">Categoría</th><th class="font-medium">Tarjeta</th><th class="px-5 text-right font-medium">Monto</th></tr>
                </thead>
                <tbody class="divide-y divide-white/[0.04]">
                    @forelse ($report['movements'] as $movement)
                        @php($categoryColor = $colors[$movement['categoria'] ?? ''] ?? '#8b93a7')
                        <tr data-movement data-merchant="{{ $movement['comercio'] ?? '' }}" data-category="{{ $movement['categoria'] ?? '' }}" data-card="{{ $movement['tarjeta'] ?? '' }}" class="transition hover:bg-white/[0.04]">
                            <td class="px-5 py-3.5 tabular-nums text-slate-400">{{ $movement['fecha'] ?? '' }}</td>
                            <td class="font-medium text-slate-100">{{ $movement['comercio'] ?? '' }}</td>
                            <td><span class="inline-flex items-center gap-2 rounded-full px-2.5 py-1 text-xs text-slate-200 ring-1 ring-white/10" style="background: {{ $categoryColor }}22"><span class="size-1.5 rounded-full" style="background: {{ $categoryColor }}"></span>{{ $movement['categoria'] ?? '' }}</span></td>
                            <td class="text-slate-400">{{ $movement['tarjeta'] ?? '' }}</td>
                            <td @class(['px-5 text-right font-medium tabular-nums', 'text-rose-300' => ($movement['monto_mxn'] ?? 0) < 0, 'text-emerald-300' => ($movement['monto_mxn'] ?? 0) > 0])>{{ $money($movement['monto_mxn'] ?? null) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-10 text-center text-slate-400">Sin movimientos en este periodo.</td></tr>
                    @endforelse
                    <tr id="movements-empty" hidden><td colspan="5" class="py-10 text-center text-slate-400">Ningún movimiento coincide con los filtros.</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    @if ($report['note'])
        <aside class="animate-rise flex gap-4 rounded-3xl border border-indigo-400/15 bg-indigo-500/[0.06] px-6 py-5 text-sm leading-relaxed text-slate-300" style="{{ $delay(12) }}">
            <span class="mt-0.5 shrink-0 text-indigo-300">{!! $icon('info') !!}</span>
            <p>{{ $report['note'] }}</p>
        </aside>
    @endif

    <section id="historial" class="{{ $card }} animate-rise scroll-mt-8" style="{{ $delay(13) }}">
        {!! $heading('Historial de registros', 'clock', 'slate') !!}
        <div class="mt-6 overflow-x-auto rounded-2xl border border-white/5">
            <table class="w-full min-w-[40rem] text-left text-sm">
                <thead class="bg-white/[0.03] text-xs uppercase tracking-wider text-slate-400">
                    <tr><th class="px-5 py-3.5 font-medium">Recibido</th><th class="font-medium">Mes</th><th class="font-medium">ID</th><th class="text-right font-medium">Gastos</th><th class="text-right font-medium">Salud</th><th class="px-5 text-right font-medium">Estado</th></tr>
                </thead>
                <tbody class="divide-y divide-white/[0.04]">
                    @foreach ($history as $item)
                        @php($isCurrent = $item['row_id'] === $report['row_id'])
                        <tr @class(['transition hover:bg-white/[0.04]', 'bg-indigo-500/[0.08] shadow-[inset_3px_0_0_#818cf8]' => $isCurrent])>
                            <td class="px-5 py-4 tabular-nums text-slate-400">{{ $item['received_at'] }}</td>
                            <td><a href="{{ route('dashboard', ['reporte' => $item['row_id']]) }}" class="font-semibold text-indigo-300 transition hover:text-indigo-200 hover:underline">{{ $item['month_label'] }}</a></td>
                            <td class="font-mono text-xs text-slate-400">{{ $item['request_id'] }}</td>
                            <td class="text-right tabular-nums text-white">{{ $money($item['expenses']) }}</td>
                            <td class="text-right tabular-nums text-white">{{ $item['health'] ?? '—' }}</td>
                            <td class="px-5 text-right">
                                <span class="inline-flex flex-wrap justify-end gap-1.5">
                                    <span @class(['rounded-full px-2.5 py-1 text-xs ring-1', 'bg-amber-400/10 text-amber-300 ring-amber-400/25' => $item['is_superseded'], 'bg-emerald-400/10 text-emerald-300 ring-emerald-400/25' => ! $item['is_superseded']])>{{ $item['is_superseded'] ? 'Reemplazada' : 'Vigente' }}</span>
                                    @if ($isCurrent)
                                        <span class="rounded-full bg-indigo-400/15 px-2.5 py-1 text-xs text-indigo-200 ring-1 ring-indigo-400/30">viendo</span>
                                    @endif
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <script type="application/json" id="chart-data">{!! Illuminate\Support\Js::encode($charts) !!}</script>
@endif
</main>
</body>
</html>
