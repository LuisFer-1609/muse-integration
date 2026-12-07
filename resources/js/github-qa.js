const SEVERITY_META = {
    critical: {
        label: 'Crítica',
        badgeClass: 'bg-red-50 text-red-700 ring-1 ring-inset ring-red-200',
        dotClass: 'bg-red-600',
    },
    high: {
        label: 'Alta',
        badgeClass: 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-200',
        dotClass: 'bg-rose-500',
    },
    medium: {
        label: 'Media',
        badgeClass: 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-200',
        dotClass: 'bg-amber-500',
    },
    low: {
        label: 'Baja',
        badgeClass: 'bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-200',
        dotClass: 'bg-sky-500',
    },
};

const CONSOLE_STATUS_META = {
    created: 'bg-blue-50 text-blue-700 ring-1 ring-inset ring-blue-200',
    duplicate: 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-200',
    closed: 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-200',
    status: 'bg-slate-100 text-slate-700 ring-1 ring-inset ring-slate-200',
    info: 'bg-slate-100 text-slate-700 ring-1 ring-inset ring-slate-200',
};

const STOP_WORDS = new Set([
    'el', 'la', 'los', 'las', 'de', 'del', 'en', 'un', 'una', 'unos', 'unas',
    'al', 'por', 'para', 'con', 'sin', 'que', 'se', 'no', 'es', 'son', 'al',
    'fix', 'bug', 'feat', 'chore', 'issue', 'error', 'fallo', 'muse',
]);

const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;');

const safeGitHubUrl = (url, fallbackUrl) => {
    if (typeof url === 'string' && url.startsWith('https://github.com/')) {
        return url;
    }

    return fallbackUrl;
};

const slugify = (text) => String(text ?? '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/^fix\([^)]+\):\s*/i, '')
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .slice(0, 36) || 'bug-fix';

const currentTimeLabel = () => {
    const now = new Date();
    const hours = String(now.getHours()).padStart(2, '0');
    const minutes = String(now.getMinutes()).padStart(2, '0');

    return `${hours}:${minutes}`;
};

const currentTimestampUtc = () => {
    const now = new Date();
    const pad = (n) => String(n).padStart(2, '0');

    return `${now.getUTCFullYear()}-${pad(now.getUTCMonth() + 1)}-${pad(now.getUTCDate())} ${pad(now.getUTCHours())}:${pad(now.getUTCMinutes())} UTC`;
};

const tokenize = (text) => {
    const cleaned = String(text ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9\s]+/g, ' ');

    return new Set(
        cleaned
            .split(/\s+/)
            .filter((word) => word.length > 2 && !STOP_WORDS.has(word))
    );
};

const similarityScore = (a, b) => {
    const tokensA = tokenize(a);
    const tokensB = tokenize(b);

    if (tokensA.size === 0 || tokensB.size === 0) {
        return 0;
    }

    let intersection = 0;

    for (const token of tokensA) {
        if (tokensB.has(token)) {
            intersection += 1;
        }
    }

    const union = new Set([...tokensA, ...tokensB]).size;

    return union === 0 ? 0 : intersection / union;
};

const inferSeverityFromText = (text, labels = []) => {
    const labelJoined = labels.join(' ').toLowerCase();
    const combined = `${labelJoined} ${String(text ?? '').toLowerCase()}`;

    if (/(severity:critical|\bcritical\b|cr[ií]tic[oa]|500|crash|ca[ií]da|seguridad|bloqueo total)/.test(combined)) {
        return 'critical';
    }

    if (/(severity:high|\bhigh\b|\balta\b|\balto\b|no actualiza|falla|roto|duplic|webhook|timeout|error)/.test(combined)) {
        return 'high';
    }

    if (/(severity:low|\blow\b|\bbaja\b|\bbajo\b|typo|ortograf|acento|mojibake|est[eé]tico|margen)/.test(combined)) {
        return 'low';
    }

    return 'medium';
};

const inferScopeFromText = (text) => {
    const match = String(text ?? '').match(/^(?:fix|feat|chore|refactor)\(([a-z0-9_-]+)\):/i);

    if (match) {
        return match[1].toLowerCase();
    }

    const lower = String(text ?? '').toLowerCase();

    if (/(badge|pestaña|navbar|header|ui|bot[oó]n|filtro|tabla)/.test(lower)) {
        return 'ui';
    }

    if (/(messenger|webhook|whatsapp)/.test(lower)) {
        return 'messenger';
    }

    if (/(reporte|api|sync|sincroniz)/.test(lower)) {
        return 'api';
    }

    if (/(finanzas|dashboard|kpi|gr[aá]fica)/.test(lower)) {
        return 'dashboard';
    }

    return 'qa';
};

const normalizeTitle = (rawText, scope) => {
    const cleaned = rawText
        .replace(/\[(critical|high|medium|low|cr[ií]tica|alta|media|baja)\]/gi, '')
        .replace(/severity:(critical|high|medium|low)/gi, '')
        .trim();

    if (/^(?:fix|feat|chore|refactor)\([^)]+\):/i.test(cleaned)) {
        return cleaned;
    }

    return `fix(${scope}): ${cleaned}`;
};

const parseGitHubIssueBody = (body, title) => {
    const raw = String(body ?? '').trim();

    if (!raw) {
        return {
            description: `Issue sincronizado desde GitHub para "${title}". Sin cuerpo detallado en el ticket original.`,
            steps: [
                'Abrir el issue en LuisFer-1609/muse-integration para revisar el contexto completo.',
                'Reproducir el comportamiento reportado en el entorno local de muse-integration.',
            ],
            actual: 'Comportamiento anómalo reportado directamente en GitHub Issues.',
            expected: 'El módulo afectado opera conforme a las pruebas y reglas de MUSE.',
        };
    }

    const extractSection = (pattern) => {
        const match = raw.match(pattern);

        return match ? match[1].trim() : null;
    };

    const description = extractSection(/(?:^|\n)#{1,3}\s*Descripci[oó]n\s*\n+([\s\S]*?)(?=\n#{1,3}\s|$)/i)
        || raw.split(/\n{2,}/)[0].replace(/^#+\s*/, '').trim();

    const stepsRaw = extractSection(/(?:^|\n)#{1,3}\s*Pasos(?:\s+para\s+reproducir)?\s*\n+([\s\S]*?)(?=\n#{1,3}\s|$)/i);
    const steps = stepsRaw
        ? stepsRaw
            .split('\n')
            .map((line) => line.replace(/^\s*(?:\d+[.)]|[-*])\s*/, '').trim())
            .filter(Boolean)
        : [
            'Consultar el reporte completo en GitHub Issues.',
            'Verificar los logs y reproducir el flujo afectado en /dashboard.',
        ];

    const actual = extractSection(/(?:^|\n)#{1,3}\s*Resultado\s+(?:obtenido|actual)\s*\n+([\s\S]*?)(?=\n#{1,3}\s|$)/i)
        || 'Ver detalle del resultado obtenido en el cuerpo del issue en GitHub.';

    const expected = extractSection(/(?:^|\n)#{1,3}\s*Resultado\s+esperado\s*\n+([\s\S]*?)(?=\n#{1,3}\s|$)/i)
        || 'El flujo debe completarse sin errores ni inconsistencias visuales o de datos.';

    return { description, steps, actual, expected };
};

const mapGitHubIssue = (item, fallbackIssuesUrl) => {
    const labels = Array.isArray(item.labels)
        ? item.labels
            .map((label) => (typeof label === 'string' ? label : label?.name))
            .filter(Boolean)
        : [];

    const severity = inferSeverityFromText(item.title, labels);
    const body = String(item.body ?? '');
    const branchMatch = body.match(/\b(fix\/[a-z0-9._/-]+)\b/i);
    const branch = branchMatch ? branchMatch[1] : `fix/${item.number}-${slugify(item.title)}`;

    const todayPrefix = new Date().toISOString().slice(0, 10);
    const resolvedToday = item.state === 'closed' && typeof item.closed_at === 'string' && item.closed_at.startsWith(todayPrefix);
    const createdAt = typeof item.created_at === 'string'
        ? `${item.created_at.slice(0, 10)} ${item.created_at.slice(11, 16)} UTC`
        : currentTimestampUtc();

    return {
        id: Number(item.number),
        title: String(item.title ?? `Issue #${item.number}`),
        severity,
        labels: labels.length > 0 ? labels : ['bug', `severity:${severity}`],
        branch,
        state: item.state === 'closed' ? 'closed' : 'open',
        url: safeGitHubUrl(item.html_url, fallbackIssuesUrl),
        source: 'github',
        created_at: createdAt,
        resolved_today: resolvedToday,
        template: parseGitHubIssueBody(body, item.title),
    };
};

const initGitHubQa = () => {
    const dataNode = document.getElementById('github-qa-data');

    if (!dataNode) {
        return;
    }

    const initial = JSON.parse(dataNode.textContent);
    const fallbackIssues = structuredClone(initial.issues ?? []);

    const state = {
        repository: initial.repository ?? 'LuisFer-1609/muse-integration',
        issuesUrl: initial.issues_url ?? 'https://github.com/LuisFer-1609/muse-integration/issues',
        issuesApiUrl: initial.issues_api_url ?? 'https://api.github.com/repos/LuisFer-1609/muse-integration/issues',
        mode: 'fallback',
        issues: structuredClone(fallbackIssues),
        consoleEntries: structuredClone(initial.console ?? []),
        duplicatesAvoided: Number(initial.summary?.duplicates_avoided ?? 0),
        resolvedToday: Number(initial.summary?.resolved_today ?? 0),
        expandedIds: new Set(),
        hasLocalMutations: false,
    };

    const navBadge = document.getElementById('nav-github-qa-badge');
    const kpiOpen = document.getElementById('kpi-open-bugs');
    const kpiCriticalHigh = document.getElementById('kpi-critical-high');
    const kpiDuplicates = document.getElementById('kpi-duplicates-avoided');
    const kpiResolvedToday = document.getElementById('kpi-resolved-today');

    const issuesList = document.getElementById('qa-issues-list');
    const issuesCount = document.getElementById('qa-issues-count');
    const issuesEmpty = document.getElementById('qa-issues-empty');
    const dataSourceBadge = document.getElementById('qa-data-source');
    const syncMessage = document.getElementById('qa-sync-message');
    const syncButton = document.getElementById('qa-sync-github');
    const fallbackButton = document.getElementById('qa-use-fallback');

    const searchInput = document.getElementById('qa-filter-search');
    const severitySelect = document.getElementById('qa-filter-severity');
    const stateSelect = document.getElementById('qa-filter-state');

    const consoleCard = document.getElementById('qa-console-card');
    const consoleFeed = document.getElementById('qa-console-feed');
    const commandForm = document.getElementById('qa-command-form');
    const commandInput = document.getElementById('qa-command-input');
    const focusConsoleButton = document.getElementById('qa-focus-console-btn');

    const updateKpis = () => {
        const openIssues = state.issues.filter((issue) => issue.state === 'open');
        const criticalHigh = openIssues.filter((issue) => issue.severity === 'critical' || issue.severity === 'high');

        if (kpiOpen) {
            kpiOpen.textContent = String(openIssues.length);
        }

        if (kpiCriticalHigh) {
            kpiCriticalHigh.textContent = String(criticalHigh.length);
        }

        if (kpiDuplicates) {
            kpiDuplicates.textContent = String(state.duplicatesAvoided);
        }

        if (kpiResolvedToday) {
            kpiResolvedToday.textContent = String(state.resolvedToday);
        }

        if (navBadge) {
            navBadge.textContent = String(openIssues.length);
        }
    };

    const getFilteredIssues = () => {
        const term = (searchInput?.value ?? '').trim().toLowerCase();
        const severity = severitySelect?.value ?? '';
        const status = stateSelect?.value ?? '';

        return state.issues.filter((issue) => {
            if (severity && issue.severity !== severity) {
                return false;
            }

            if (status && issue.state !== status) {
                return false;
            }

            if (!term) {
                return true;
            }

            const haystack = [
                `#${issue.id}`,
                String(issue.id),
                issue.title,
                issue.branch,
                ...(issue.labels ?? []),
                issue.template?.description ?? '',
            ]
                .join(' ')
                .toLowerCase();

            return haystack.includes(term);
        });
    };

    const renderIssueCard = (issue) => {
        const sev = SEVERITY_META[issue.severity] ?? SEVERITY_META.medium;
        const isClosed = issue.state === 'closed';
        const isExpanded = state.expandedIds.has(issue.id);
        const statusBadgeClass = isClosed
            ? 'bg-emerald-50 text-emerald-700 ring-emerald-200'
            : 'bg-slate-100 text-slate-700 ring-slate-200';
        const statusLabel = isClosed ? 'Cerrado' : 'Abierto';
        const labelsHtml = (issue.labels ?? [])
            .map((label) => `<span class="inline-flex items-center rounded-full bg-white px-2 py-0.5 text-[11px] font-medium text-slate-600 ring-1 ring-inset ring-slate-200">${escapeHtml(label)}</span>`)
            .join('');
        const stepsHtml = (issue.template?.steps ?? [])
            .map((step) => `<li>${escapeHtml(step)}</li>`)
            .join('');
        const issueUrl = safeGitHubUrl(issue.url, state.issuesUrl);

        return `
            <article class="qa-issue-item transition hover:bg-slate-50/70" data-issue-id="${escapeHtml(issue.id)}">
                <div class="px-5 py-4 sm:px-6">
                    <div class="flex items-start justify-between gap-3">
                        <button
                            type="button"
                            data-issue-toggle="${escapeHtml(issue.id)}"
                            aria-expanded="${isExpanded ? 'true' : 'false'}"
                            class="group flex min-w-0 flex-1 cursor-pointer items-start gap-3 text-left"
                        >
                            <span class="mt-0.5 shrink-0 font-mono text-xs font-semibold tabular-nums text-slate-500">#${escapeHtml(issue.id)}</span>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-sm font-semibold leading-snug text-slate-900 group-hover:text-blue-700">${escapeHtml(issue.title)}</h3>
                                </div>
                                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium ${sev.badgeClass}">
                                        <span class="size-1.5 rounded-full ${sev.dotClass}" aria-hidden="true"></span>
                                        ${sev.label}
                                    </span>
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${statusBadgeClass}">${statusLabel}</span>
                                    <span class="inline-flex items-center rounded-md bg-slate-50 px-2 py-0.5 font-mono text-[11px] text-slate-600 ring-1 ring-inset ring-slate-200">${escapeHtml(issue.branch)}</span>
                                    ${labelsHtml}
                                </div>
                            </div>
                        </button>

                        <div class="flex shrink-0 items-center gap-2">
                            <a
                                href="${escapeHtml(issueUrl)}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 transition hover:bg-slate-50 hover:text-slate-900"
                            >
                                <span>GitHub</span>
                                <span aria-hidden="true">↗</span>
                            </a>
                            <button
                                type="button"
                                data-issue-toggle="${escapeHtml(issue.id)}"
                                aria-label="Ver detalles de #${escapeHtml(issue.id)}"
                                aria-expanded="${isExpanded ? 'true' : 'false'}"
                                class="grid size-7 cursor-pointer place-items-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-900"
                            >
                                <span class="qa-chevron text-xs transition-transform ${isExpanded ? 'rotate-180' : ''}">▾</span>
                            </button>
                        </div>
                    </div>

                    <div data-issue-panel="${escapeHtml(issue.id)}" ${isExpanded ? '' : 'hidden'} class="mt-4 rounded-xl border border-slate-200/90 bg-slate-50/70 p-4 text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/80 pb-3">
                            <p class="text-xs font-medium uppercase tracking-wider text-slate-500">Plantilla generada por Muse</p>
                            <span class="text-xs tabular-nums text-slate-500">${escapeHtml(issue.created_at ?? '')}</span>
                        </div>

                        <div class="mt-3 space-y-4">
                            <div>
                                <h4 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Descripción</h4>
                                <p class="mt-1 leading-relaxed text-slate-700">${escapeHtml(issue.template?.description ?? '')}</p>
                            </div>

                            <div>
                                <h4 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Pasos para reproducir</h4>
                                <ol class="mt-1.5 list-decimal space-y-1 pl-5 text-slate-700">${stepsHtml}</ol>
                            </div>

                            <div class="grid gap-3 sm:grid-cols-2">
                                <div class="rounded-lg border border-red-200/70 bg-red-50/40 p-3">
                                    <h4 class="text-xs font-semibold uppercase tracking-wider text-red-700">Resultado obtenido</h4>
                                    <p class="mt-1 text-xs leading-relaxed text-slate-700">${escapeHtml(issue.template?.actual ?? '')}</p>
                                </div>
                                <div class="rounded-lg border border-emerald-200/70 bg-emerald-50/40 p-3">
                                    <h4 class="text-xs font-semibold uppercase tracking-wider text-emerald-700">Resultado esperado</h4>
                                    <p class="mt-1 text-xs leading-relaxed text-slate-700">${escapeHtml(issue.template?.expected ?? '')}</p>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200/80 pt-3 text-xs">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-slate-500">Rama sugerida:</span>
                                <code class="rounded bg-white px-2 py-0.5 font-mono text-slate-700 ring-1 ring-inset ring-slate-200">${escapeHtml(issue.branch)}</code>
                                <button
                                    type="button"
                                    data-copy-branch="${escapeHtml(issue.branch)}"
                                    class="cursor-pointer rounded-md border border-slate-200 bg-white px-2 py-0.5 font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                >Copiar</button>
                            </div>
                            ${isClosed ? '' : `
                                <button
                                    type="button"
                                    data-quick-close="${escapeHtml(issue.id)}"
                                    class="cursor-pointer rounded-lg border border-slate-200 bg-white px-2.5 py-1 font-medium text-slate-700 transition hover:border-emerald-200 hover:bg-emerald-50 hover:text-emerald-700"
                                >Simular CERRAR BUG #${escapeHtml(issue.id)}</button>
                            `}
                        </div>
                    </div>
                </div>
            </article>
        `;
    };

    const renderIssues = () => {
        if (!issuesList) {
            return;
        }

        const filtered = getFilteredIssues();
        issuesList.innerHTML = filtered.map(renderIssueCard).join('');

        if (issuesCount) {
            issuesCount.textContent = String(filtered.length);
        }

        if (issuesEmpty) {
            issuesEmpty.hidden = filtered.length > 0;
        }
    };

    const renderConsole = () => {
        if (!consoleFeed) {
            return;
        }

        consoleFeed.innerHTML = state.consoleEntries
            .map((entry) => {
                const badgeClass = CONSOLE_STATUS_META[entry.status] ?? CONSOLE_STATUS_META.info;

                return `
                    <article class="rounded-xl border border-slate-200/90 bg-white p-3.5 text-xs shadow-2xs">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="rounded-md bg-slate-900 px-2 py-0.5 font-mono text-[11px] font-medium text-white">${escapeHtml(entry.type)}</span>
                            <div class="flex items-center gap-2">
                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ${badgeClass}">${escapeHtml(entry.status_label)}</span>
                                <span class="tabular-nums text-slate-400">${escapeHtml(entry.timestamp)}</span>
                            </div>
                        </div>
                        <p class="mt-2.5 rounded-lg border border-slate-100 bg-slate-50 px-2.5 py-2 font-mono text-[11px] leading-relaxed break-words text-slate-800">${escapeHtml(entry.command)}</p>
                        <p class="mt-2 leading-relaxed text-slate-600">${escapeHtml(entry.response)}</p>
                    </article>
                `;
            })
            .join('');

        consoleFeed.scrollTop = 0;
    };

    const pushConsoleEntry = (entry) => {
        state.consoleEntries.unshift({
            id: `cmd-${Date.now()}`,
            timestamp: currentTimeLabel(),
            ...entry,
        });
        renderConsole();
    };

    const nextIssueId = () => state.issues.reduce((max, item) => Math.max(max, Number(item.id) || 0), 100) + 1;

    const createLocalBug = ({ rawCommand, type, bodyText, checkDuplicates }) => {
        const cleanedBody = bodyText.trim();

        if (!cleanedBody) {
            pushConsoleEntry({
                type,
                command: rawCommand,
                status: 'info',
                status_label: 'Falta detalle',
                response: `Indica el título o detalle del problema después de "${type}:".`,
            });

            return;
        }

        if (checkDuplicates) {
            let bestMatch = null;
            let bestScore = 0;

            for (const issue of state.issues) {
                if (issue.state !== 'open') {
                    continue;
                }

                const score = similarityScore(cleanedBody, `${issue.title} ${issue.template?.description ?? ''}`);

                if (score > bestScore) {
                    bestScore = score;
                    bestMatch = issue;
                }
            }

            if (bestMatch && bestScore >= 0.42) {
                state.duplicatesAvoided += 1;
                updateKpis();

                pushConsoleEntry({
                    type,
                    command: rawCommand,
                    status: 'duplicate',
                    status_label: `Duplicado evitado · #${bestMatch.id}`,
                    response: `Muse detectó ${Math.round(bestScore * 100)}% de similitud con #${bestMatch.id} (${bestMatch.title}). Se evitó crear un ticket duplicado.`,
                });

                return;
            }
        }

        const id = nextIssueId();
        const scope = inferScopeFromText(cleanedBody);
        const title = normalizeTitle(cleanedBody, scope);
        const severity = inferSeverityFromText(cleanedBody);
        const branch = `fix/${id}-${slugify(title)}`;
        const labels = Array.from(new Set(['bug', `severity:${severity}`, `area:${scope}`, 'source:whatsapp']));

        const newIssue = {
            id,
            title,
            severity,
            labels,
            branch,
            state: 'open',
            url: state.issuesUrl,
            source: 'whatsapp',
            created_at: currentTimestampUtc(),
            resolved_today: false,
            template: {
                description: `Reporte recibido vía WhatsApp (${type}) para ${state.repository}: ${cleanedBody}.`,
                steps: [
                    `Abrir el módulo ${scope} dentro de /dashboard en ${state.repository}.`,
                    `Reproducir el escenario reportado: "${cleanedBody}".`,
                    'Validar el estado de los componentes y contadores asociados.',
                ],
                actual: `Se presenta la incidencia reportada: ${cleanedBody}.`,
                expected: 'El flujo se actualiza de forma consistente y sin regresiones en el panel de MUSE.',
            },
        };

        state.issues.unshift(newIssue);
        state.expandedIds.add(id);
        state.hasLocalMutations = true;

        if (stateSelect && stateSelect.value === 'closed') {
            stateSelect.value = '';
        }

        if (severitySelect && severitySelect.value && severitySelect.value !== severity) {
            severitySelect.value = '';
        }

        if (searchInput && searchInput.value.trim() !== '') {
            searchInput.value = '';
        }

        updateKpis();
        renderIssues();

        pushConsoleEntry({
            type,
            command: rawCommand,
            status: 'created',
            status_label: `GitHub 201 · #${id}`,
            response: `Issue #${id} creado en ${state.repository} con severidad ${SEVERITY_META[severity].label}. Rama sugerida: ${branch}.`,
        });
    };

    const closeLocalBug = (rawCommand, idNumber, note) => {
        const target = state.issues.find((issue) => Number(issue.id) === Number(idNumber));

        if (!target) {
            pushConsoleEntry({
                type: 'CERRAR BUG',
                command: rawCommand,
                status: 'info',
                status_label: 'No encontrado',
                response: `No se encontró el issue #${idNumber} en el tablero activo de ${state.repository}.`,
            });

            return;
        }

        if (target.state === 'closed') {
            pushConsoleEntry({
                type: 'CERRAR BUG',
                command: rawCommand,
                status: 'info',
                status_label: 'Ya cerrado',
                response: `El issue #${target.id} ya se encontraba en estado Cerrado.`,
            });

            return;
        }

        target.state = 'closed';
        target.resolved_today = true;

        if (!target.labels.includes('resolved:whatsapp')) {
            target.labels = [...target.labels, 'resolved:whatsapp'];
        }

        state.resolvedToday += 1;
        state.hasLocalMutations = true;
        updateKpis();
        renderIssues();

        const extraNote = note ? ` Nota registrada: "${note}".` : '';

        pushConsoleEntry({
            type: 'CERRAR BUG',
            command: rawCommand,
            status: 'closed',
            status_label: `GitHub 200 · #${target.id} cerrado`,
            response: `Issue #${target.id} marcado como Cerrado en ${state.repository}.${extraNote} Badge y KPIs actualizados al instante.`,
        });
    };

    const reportStatus = (rawCommand) => {
        const open = state.issues.filter((issue) => issue.state === 'open');
        const critical = open.filter((issue) => issue.severity === 'critical').length;
        const high = open.filter((issue) => issue.severity === 'high').length;
        const medium = open.filter((issue) => issue.severity === 'medium').length;
        const low = open.filter((issue) => issue.severity === 'low').length;

        pushConsoleEntry({
            type: 'ESTATUS BUGS',
            command: rawCommand,
            status: 'status',
            status_label: `${open.length} abiertos`,
            response: `${state.repository} · ${open.length} abiertos (${critical} críticos, ${high} altos, ${medium} medios, ${low} bajos) · ${state.duplicatesAvoided} duplicados evitados · ${state.resolvedToday} resueltos hoy.`,
        });
    };

    const executeCommand = (input) => {
        const raw = String(input ?? '').trim();

        if (!raw) {
            return;
        }

        const directMatch = raw.match(/^BUG\s+DIRECTO\s*:\s*([\s\S]*)$/i);

        if (directMatch) {
            createLocalBug({
                rawCommand: raw,
                type: 'BUG DIRECTO',
                bodyText: directMatch[1],
                checkDuplicates: false,
            });

            return;
        }

        const bugMatch = raw.match(/^BUG\s*:\s*([\s\S]*)$/i);

        if (bugMatch) {
            createLocalBug({
                rawCommand: raw,
                type: 'BUG',
                bodyText: bugMatch[1],
                checkDuplicates: true,
            });

            return;
        }

        const closeMatch = raw.match(/^CERRAR\s+BUG\s*#?(\d+)(?:\s+([\s\S]*))?$/i);

        if (closeMatch) {
            closeLocalBug(raw, Number(closeMatch[1]), (closeMatch[2] ?? '').trim());

            return;
        }

        if (/^ESTATUS\s+BUGS\b/i.test(raw)) {
            reportStatus(raw);

            return;
        }

        pushConsoleEntry({
            type: 'COMANDO',
            command: raw,
            status: 'info',
            status_label: 'Formato no reconocido',
            response: 'Usa uno de los comandos soportados: "BUG:", "BUG DIRECTO:", "CERRAR BUG #ID" o "ESTATUS BUGS".',
        });
    };

    const setSourceIndicator = ({ mode, badgeText, messageText }) => {
        state.mode = mode;

        if (dataSourceBadge) {
            dataSourceBadge.textContent = badgeText;
            dataSourceBadge.className = mode === 'github'
                ? 'inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-inset ring-emerald-200'
                : 'inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600 ring-1 ring-inset ring-slate-200';
        }

        if (syncMessage) {
            syncMessage.textContent = messageText;
        }

        if (fallbackButton) {
            fallbackButton.hidden = mode !== 'github';
        }
    };

    const syncFromGitHub = async ({ silent = false } = {}) => {
        if (syncButton) {
            syncButton.disabled = true;
            syncButton.textContent = 'Sincronizando...';
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => controller.abort(), 6000);

        try {
            const response = await fetch(`${state.issuesApiUrl}?state=all&per_page=30`, {
                headers: { Accept: 'application/vnd.github+json' },
                signal: controller.signal,
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const payload = await response.json();
            const realIssues = Array.isArray(payload)
                ? payload.filter((item) => !item.pull_request).map((item) => mapGitHubIssue(item, state.issuesUrl))
                : [];

            if (realIssues.length === 0) {
                if (state.mode === 'github') {
                    state.issues = structuredClone(fallbackIssues);
                    state.expandedIds.clear();
                    updateKpis();
                    renderIssues();
                }

                setSourceIndicator({
                    mode: 'fallback',
                    badgeText: 'Fallback local · 0 issues en API',
                    messageText: `La API pública de ${state.repository} no devolvió issues todavía; se muestran datos de ejemplo de muse-integration.`,
                });

                return;
            }

            if (silent && state.hasLocalMutations) {
                return;
            }

            state.issues = realIssues;
            state.resolvedToday = realIssues.filter((issue) => issue.resolved_today).length;
            state.expandedIds.clear();
            state.hasLocalMutations = false;
            updateKpis();
            renderIssues();
            setSourceIndicator({
                mode: 'github',
                badgeText: `GitHub API · ${realIssues.length} issues`,
                messageText: `Sincronizado en vivo con ${state.repository}. Haz clic en un issue para desplegar la plantilla de Muse.`,
            });
        } catch {
            if (!silent) {
                setSourceIndicator({
                    mode: 'fallback',
                    badgeText: 'Fallback local · API sin conexión',
                    messageText: `No se pudo leer la API pública de GitHub en este momento; continuando con datos de ejemplo de ${state.repository}.`,
                });
            }
        } finally {
            window.clearTimeout(timer);

            if (syncButton) {
                syncButton.disabled = false;
                syncButton.textContent = 'Cargar desde GitHub';
            }
        }
    };

    issuesList?.addEventListener('click', (event) => {
        const copyBtn = event.target.closest('[data-copy-branch]');

        if (copyBtn) {
            const branch = copyBtn.dataset.copyBranch ?? '';

            if (branch && navigator.clipboard?.writeText) {
                navigator.clipboard.writeText(branch).then(() => {
                    const original = copyBtn.textContent;
                    copyBtn.textContent = 'Copiada';
                    window.setTimeout(() => {
                        copyBtn.textContent = original;
                    }, 1500);
                }).catch(() => {});
            }

            return;
        }

        const quickCloseBtn = event.target.closest('[data-quick-close]');

        if (quickCloseBtn) {
            const issueId = quickCloseBtn.dataset.quickClose;
            executeCommand(`CERRAR BUG #${issueId} verificado desde tablero QA`);

            return;
        }

        const toggleBtn = event.target.closest('[data-issue-toggle]');

        if (!toggleBtn) {
            return;
        }

        const issueId = Number(toggleBtn.dataset.issueToggle);

        if (state.expandedIds.has(issueId)) {
            state.expandedIds.delete(issueId);
        } else {
            state.expandedIds.add(issueId);
        }

        renderIssues();
    });

    for (const control of [searchInput, severitySelect, stateSelect]) {
        control?.addEventListener('input', renderIssues);
        control?.addEventListener('change', renderIssues);
    }

    syncButton?.addEventListener('click', () => {
        syncFromGitHub({ silent: false });
    });

    fallbackButton?.addEventListener('click', () => {
        state.issues = structuredClone(fallbackIssues);
        state.resolvedToday = Number(initial.summary?.resolved_today ?? 0);
        state.expandedIds.clear();
        updateKpis();
        renderIssues();
        setSourceIndicator({
            mode: 'fallback',
            badgeText: 'Datos demo · muse-integration',
            messageText: 'Mostrando issues de ejemplo de muse-integration. Puedes sincronizar con GitHub API en cualquier momento.',
        });
    });

    focusConsoleButton?.addEventListener('click', () => {
        consoleCard?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        consoleCard?.classList.add('ring-2', 'ring-slate-900/15');
        window.setTimeout(() => {
            consoleCard?.classList.remove('ring-2', 'ring-slate-900/15');
        }, 1200);
        commandInput?.focus();
    });

    document.querySelectorAll('[data-command-preset]').forEach((button) => {
        button.addEventListener('click', () => {
            if (!commandInput) {
                return;
            }

            commandInput.value = button.dataset.commandPreset ?? '';
            commandInput.focus();
            commandInput.setSelectionRange(commandInput.value.length, commandInput.value.length);
        });
    });

    commandForm?.addEventListener('submit', (event) => {
        event.preventDefault();

        if (!commandInput) {
            return;
        }

        const command = commandInput.value;

        if (!command.trim()) {
            commandInput.focus();

            return;
        }

        executeCommand(command);
        commandInput.value = '';
        commandInput.focus();
    });

    commandInput?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            commandForm?.requestSubmit();
        }
    });

    updateKpis();
    syncFromGitHub({ silent: true });
};

initGitHubQa();
