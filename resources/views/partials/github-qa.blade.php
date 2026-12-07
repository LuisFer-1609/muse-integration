@php
    $qaField = 'rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 hover:border-slate-300 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/15';
    $severityMeta = [
        'critical' => ['Crítica', 'bg-red-50 text-red-700 ring-1 ring-inset ring-red-200', 'bg-red-600'],
        'high' => ['Alta', 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-200', 'bg-rose-500'],
        'medium' => ['Media', 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-200', 'bg-amber-500'],
        'low' => ['Baja', 'bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-200', 'bg-sky-500'],
    ];
    $consoleStatusMeta = [
        'created' => 'bg-blue-50 text-blue-700 ring-1 ring-inset ring-blue-200',
        'duplicate' => 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-200',
        'closed' => 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-200',
        'status' => 'bg-slate-100 text-slate-700 ring-1 ring-inset ring-slate-200',
        'info' => 'bg-slate-100 text-slate-700 ring-1 ring-inset ring-slate-200',
    ];
@endphp

<header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div class="min-w-0">
        <p class="text-xs font-medium uppercase tracking-wider text-slate-500">AUTOMATIZACIÓN MUSE · GITHUB INTEGRATION</p>
        <div class="mt-1 flex flex-wrap items-center gap-3">
            <h1 class="text-2xl font-semibold tracking-tight text-slate-900 sm:text-3xl">Triaje de Bugs · muse-integration</h1>
        </div>
        <div class="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-600">
            <a href="{{ $githubQa['repository_url'] }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 rounded-md bg-white px-2.5 py-1 font-medium text-slate-700 ring-1 ring-inset ring-slate-200 transition hover:bg-slate-50 hover:text-slate-900">
                <span>{{ $githubQa['repository'] }}</span>
                <span aria-hidden="true" class="text-slate-400">↗</span>
            </a>
            <span class="rounded-md bg-white px-2.5 py-1 ring-1 ring-inset ring-slate-200">WhatsApp → GitHub</span>
            <span class="inline-flex items-center gap-1.5 rounded-md bg-white px-2.5 py-1 text-slate-700 ring-1 ring-inset ring-slate-200">
                <span class="size-1.5 rounded-full bg-emerald-500" aria-hidden="true"></span>
                <span>Webhook / API Activa</span>
            </span>
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-2 self-start text-sm sm:self-end">
        <button
            id="qa-focus-console-btn"
            type="button"
            class="inline-flex cursor-pointer items-center gap-2 rounded-lg bg-slate-900 px-3.5 py-2 font-medium text-white transition hover:bg-slate-800"
        >
            <span>Probar Comando WhatsApp</span>
        </button>
    </div>
</header>

<section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" aria-label="Indicadores de QA y triaje">
    <article class="{{ $card }}">
        <h2 class="text-xs font-medium uppercase tracking-wider text-slate-500">Bugs Abiertos</h2>
        <p id="kpi-open-bugs" class="mt-2 text-2xl font-semibold tracking-tight tabular-nums text-slate-900">{{ $githubQa['summary']['open'] }}</p>
        <p class="mt-1.5 text-xs text-slate-500">En {{ $githubQa['repository'] }}</p>
    </article>

    <article class="{{ $card }}">
        <h2 class="text-xs font-medium uppercase tracking-wider text-slate-500">Críticos / Altos</h2>
        <p id="kpi-critical-high" class="mt-2 text-2xl font-semibold tracking-tight tabular-nums text-red-700">{{ $githubQa['summary']['critical_high'] }}</p>
        <p class="mt-1.5 text-xs text-slate-500"><code class="font-mono text-[11px] text-slate-600">severity:critical</code> y <code class="font-mono text-[11px] text-slate-600">severity:high</code></p>
    </article>

    <article class="{{ $card }}">
        <h2 class="text-xs font-medium uppercase tracking-wider text-slate-500">Duplicados Evitados</h2>
        <p id="kpi-duplicates-avoided" class="mt-2 text-2xl font-semibold tracking-tight tabular-nums text-amber-700">{{ $githubQa['summary']['duplicates_avoided'] }}</p>
        <p class="mt-1.5 text-xs text-slate-500">Interceptados por Muse</p>
    </article>

    <article class="{{ $card }}">
        <h2 class="text-xs font-medium uppercase tracking-wider text-slate-500">Resueltos Hoy</h2>
        <p id="kpi-resolved-today" class="mt-2 text-2xl font-semibold tracking-tight tabular-nums text-emerald-700">{{ $githubQa['summary']['resolved_today'] }}</p>
        <p class="mt-1.5 text-xs text-slate-500">Cerrados mediante <code class="font-mono text-[11px] text-slate-600">CERRAR BUG #</code></p>
    </article>
</section>

<section class="grid items-start gap-5 *:min-w-0 lg:grid-cols-[minmax(0,65fr)_minmax(0,35fr)]">
    {{-- Columna Izquierda (65%): Tablero de Issues --}}
    <div class="{{ $surface }} overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 sm:px-6">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base font-semibold text-slate-900">Tablero de Issues</h2>
                    <span id="qa-issues-count" class="rounded-md bg-slate-100 px-2 py-0.5 text-xs font-semibold tabular-nums text-slate-600">{{ count($githubQa['issues']) }}</span>
                    <span id="qa-data-source" class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600 ring-1 ring-inset ring-slate-200">Datos demo · muse-integration</span>
                </div>
                <p id="qa-sync-message" class="mt-0.5 text-xs text-slate-500">Haz clic en cualquier issue para desplegar la plantilla completa generada por Muse.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs">
                <button
                    id="qa-sync-github"
                    type="button"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-900"
                >
                    <span>Cargar desde GitHub</span>
                </button>
                <button
                    id="qa-use-fallback"
                    type="button"
                    hidden
                    class="inline-flex cursor-pointer items-center rounded-lg border border-slate-200 bg-white px-3 py-1.5 font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                >
                    Usar fallback
                </button>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 border-b border-slate-200/80 bg-slate-50/70 px-5 py-3 sm:px-6">
            <input
                id="qa-filter-search"
                type="search"
                placeholder="Buscar por #ID, título, etiqueta o rama..."
                aria-label="Buscar issues"
                class="{{ $qaField }} min-w-[14rem] flex-1"
            >
            <select id="qa-filter-severity" aria-label="Filtrar por severidad" class="{{ $qaField }}">
                <option value="">Severidad: Todas</option>
                <option value="critical">Crítica</option>
                <option value="high">Alta</option>
                <option value="medium">Media</option>
                <option value="low">Baja</option>
            </select>
            <select id="qa-filter-state" aria-label="Filtrar por estado" class="{{ $qaField }}">
                <option value="">Estado: Todos</option>
                <option value="open">Abierto</option>
                <option value="closed">Cerrado</option>
            </select>
        </div>

        <div id="qa-issues-list" class="divide-y divide-slate-200/80">
            @foreach ($githubQa['issues'] as $issue)
                @php([$sevLabel, $sevBadge, $sevDot] = $severityMeta[$issue['severity']] ?? $severityMeta['medium'])
                @php($isClosed = $issue['state'] === 'closed')
                <article class="qa-issue-item transition hover:bg-slate-50/70" data-issue-id="{{ $issue['id'] }}">
                    <div class="px-5 py-4 sm:px-6">
                        <div class="flex items-start justify-between gap-3">
                            <button
                                type="button"
                                data-issue-toggle="{{ $issue['id'] }}"
                                aria-expanded="false"
                                class="group flex min-w-0 flex-1 cursor-pointer items-start gap-3 text-left"
                            >
                                <span class="mt-0.5 shrink-0 font-mono text-xs font-semibold tabular-nums text-slate-500">#{{ $issue['id'] }}</span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="text-sm font-semibold leading-snug text-slate-900 group-hover:text-blue-700">{{ $issue['title'] }}</h3>
                                    </div>
                                    <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium {{ $sevBadge }}">
                                            <span class="size-1.5 rounded-full {{ $sevDot }}" aria-hidden="true"></span>
                                            {{ $sevLabel }}
                                        </span>
                                        <span @class([
                                            'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset',
                                            'bg-emerald-50 text-emerald-700 ring-emerald-200' => $isClosed,
                                            'bg-slate-100 text-slate-700 ring-slate-200' => ! $isClosed,
                                        ])>{{ $isClosed ? 'Cerrado' : 'Abierto' }}</span>
                                        <span class="inline-flex items-center rounded-md bg-slate-50 px-2 py-0.5 font-mono text-[11px] text-slate-600 ring-1 ring-inset ring-slate-200">{{ $issue['branch'] }}</span>
                                        @foreach ($issue['labels'] as $label)
                                            <span class="inline-flex items-center rounded-full bg-white px-2 py-0.5 text-[11px] font-medium text-slate-600 ring-1 ring-inset ring-slate-200">{{ $label }}</span>
                                        @endforeach
                                    </div>
                                </div>
                            </button>

                            <div class="flex shrink-0 items-center gap-2">
                                <a
                                    href="{{ $issue['url'] }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-900"
                                >
                                    <span>GitHub</span>
                                    <span aria-hidden="true">↗</span>
                                </a>
                                <button
                                    type="button"
                                    data-issue-toggle="{{ $issue['id'] }}"
                                    aria-label="Ver detalles de #{{ $issue['id'] }}"
                                    aria-expanded="false"
                                    class="grid size-7 cursor-pointer place-items-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-900"
                                >
                                    <span class="qa-chevron text-xs transition-transform">▾</span>
                                </button>
                            </div>
                        </div>

                        <div data-issue-panel="{{ $issue['id'] }}" hidden class="mt-4 rounded-xl border border-slate-200/90 bg-slate-50/70 p-4 text-sm">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/80 pb-3">
                                <p class="text-xs font-medium uppercase tracking-wider text-slate-500">Plantilla generada por Muse</p>
                                <span class="text-xs tabular-nums text-slate-500">{{ $issue['created_at'] }}</span>
                            </div>

                            <div class="mt-3 space-y-4">
                                <div>
                                    <h4 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Descripción</h4>
                                    <p class="mt-1 leading-relaxed text-slate-700">{{ $issue['template']['description'] }}</p>
                                </div>

                                <div>
                                    <h4 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Pasos para reproducir</h4>
                                    <ol class="mt-1.5 list-decimal space-y-1 pl-5 text-slate-700">
                                        @foreach ($issue['template']['steps'] as $step)
                                            <li>{{ $step }}</li>
                                        @endforeach
                                    </ol>
                                </div>

                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div class="rounded-lg border border-red-200/70 bg-red-50/40 p-3">
                                        <h4 class="text-xs font-semibold uppercase tracking-wider text-red-700">Resultado obtenido</h4>
                                        <p class="mt-1 text-xs leading-relaxed text-slate-700">{{ $issue['template']['actual'] }}</p>
                                    </div>
                                    <div class="rounded-lg border border-emerald-200/70 bg-emerald-50/40 p-3">
                                        <h4 class="text-xs font-semibold uppercase tracking-wider text-emerald-700">Resultado esperado</h4>
                                        <p class="mt-1 text-xs leading-relaxed text-slate-700">{{ $issue['template']['expected'] }}</p>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200/80 pt-3 text-xs">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-slate-500">Rama sugerida:</span>
                                    <code class="rounded bg-white px-2 py-0.5 font-mono text-slate-700 ring-1 ring-inset ring-slate-200">{{ $issue['branch'] }}</code>
                                    <button
                                        type="button"
                                        data-copy-branch="{{ $issue['branch'] }}"
                                        class="cursor-pointer rounded-md border border-slate-200 bg-white px-2 py-0.5 font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                    >Copiar</button>
                                </div>
                                @if (! $isClosed)
                                    <button
                                        type="button"
                                        data-quick-close="{{ $issue['id'] }}"
                                        class="cursor-pointer rounded-lg border border-slate-200 bg-white px-2.5 py-1 font-medium text-slate-700 transition hover:border-emerald-200 hover:bg-emerald-50 hover:text-emerald-700"
                                    >Simular CERRAR BUG #{{ $issue['id'] }}</button>
                                @endif
                            </div>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>

        <div id="qa-issues-empty" hidden class="px-6 py-12 text-center text-sm text-slate-500">
            Ningún issue coincide con los filtros seleccionados.
        </div>
    </div>

    {{-- Columna Derecha (35%): Consola en Vivo de Comandos WhatsApp (Muse) --}}
    <aside id="qa-console-card" class="{{ $surface }} flex flex-col overflow-hidden transition-shadow">
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
            <div class="min-w-0">
                <h2 class="text-base font-semibold text-slate-900">Consola WhatsApp · Muse</h2>
                <p class="mt-0.5 text-xs text-slate-500">Historial de comandos y respuesta de GitHub</p>
            </div>
            <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-inset ring-emerald-200">
                <span class="size-1.5 rounded-full bg-emerald-500" aria-hidden="true"></span>
                <span>En vivo</span>
            </span>
        </div>

        <div id="qa-console-feed" class="max-h-[34rem] space-y-3 overflow-y-auto bg-slate-50/50 p-4">
            @foreach ($githubQa['console'] as $entry)
                @php($badgeClass = $consoleStatusMeta[$entry['status']] ?? $consoleStatusMeta['info'])
                <article class="rounded-xl border border-slate-200/90 bg-white p-3.5 text-xs shadow-2xs">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="rounded-md bg-slate-900 px-2 py-0.5 font-mono text-[11px] font-medium text-white">{{ $entry['type'] }}</span>
                        <div class="flex items-center gap-2">
                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium {{ $badgeClass }}">{{ $entry['status_label'] }}</span>
                            <span class="tabular-nums text-slate-400">{{ $entry['timestamp'] }}</span>
                        </div>
                    </div>
                    <p class="mt-2.5 rounded-lg border border-slate-100 bg-slate-50 px-2.5 py-2 font-mono text-[11px] leading-relaxed break-words text-slate-800">{{ $entry['command'] }}</p>
                    <p class="mt-2 leading-relaxed text-slate-600">{{ $entry['response'] }}</p>
                </article>
            @endforeach
        </div>

        <div class="border-t border-slate-200 bg-white p-4">
            <div class="mb-2.5 flex flex-wrap gap-1.5">
                <button type="button" data-command-preset="BUG DIRECTO: fix(ui): el badge de Gestión de Bugs no actualiza el contador al cerrar un issue" class="cursor-pointer rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-medium text-slate-700 transition hover:bg-slate-100">BUG DIRECTO:</button>
                <button type="button" data-command-preset="BUG: error de sincronización al cargar reportes financieros en dashboard" class="cursor-pointer rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-medium text-slate-700 transition hover:bg-slate-100">BUG:</button>
                <button type="button" data-command-preset="CERRAR BUG #108" class="cursor-pointer rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-medium text-slate-700 transition hover:bg-slate-100">CERRAR BUG #</button>
                <button type="button" data-command-preset="ESTATUS BUGS" class="cursor-pointer rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-medium text-slate-700 transition hover:bg-slate-100">ESTATUS BUGS</button>
            </div>

            <form id="qa-command-form" class="space-y-2.5">
                <label for="qa-command-input" class="sr-only">Escribir comando de WhatsApp para Muse</label>
                <textarea
                    id="qa-command-input"
                    rows="2"
                    placeholder="BUG DIRECTO: fix(ui): el badge de Gestión de Bugs no actualiza el contador al cerrar un issue"
                    class="{{ $qaField }} w-full resize-none font-mono text-xs leading-relaxed"
                ></textarea>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] text-slate-500">Enter para ejecutar · Shift+Enter nueva línea</span>
                    <button
                        type="submit"
                        class="inline-flex cursor-pointer items-center rounded-lg bg-slate-900 px-3.5 py-1.5 text-xs font-medium text-white transition hover:bg-slate-800"
                    >Enviar comando</button>
                </div>
            </form>
        </div>
    </aside>
</section>

<script type="application/json" id="github-qa-data">{!! Illuminate\Support\Js::encode($githubQa) !!}</script>
