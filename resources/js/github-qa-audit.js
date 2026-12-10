export const FREE_TEXT_KEYWORDS = [
    'arregl',
    'correg',
    'correcc',
    'solucion',
    'resuelv',
    'ajust',
    'validac',
    'error',
    'fallo',
    'fallaba',
    'bug',
    'typo',
    'ya quedo',
    'ya funciona',
    'faltaba',
    'parche',
    'evitar',
    'patch',
    'hotfix',
    'bugfix',
    'fix',
];

export const CLOSING_PATTERNS = [
    'closes #',
    'fixes #',
    'resuelve #',
];

export const GENERIC_TERMS = [
    'cambios',
    'cambio',
    'avances',
    'avance',
    'update',
    'updates',
    'actualizacion',
    'actualizaciones',
    'progreso',
    'wip',
    'varios',
    'misc',
];

export const DETECTION_META = {
    standard: {
        mode: 'standard',
        label: 'Estándar',
        badge: 'Estándar',
        badgeClass: 'bg-slate-100 text-slate-700 ring-1 ring-inset ring-slate-200',
    },
    free_text: {
        mode: 'free_text',
        label: 'Lenguaje libre',
        badge: 'Lenguaje libre',
        badgeClass: 'bg-indigo-50/80 text-indigo-700 ring-1 ring-inset ring-indigo-200/80',
    },
    diff: {
        mode: 'diff',
        label: 'Detectado por diff',
        badge: 'Por diff',
        badgeClass: 'bg-violet-50/80 text-violet-700 ring-1 ring-inset ring-violet-200/80',
    },
};

export const IMPACT_META = {
    critical: {
        tier: 'critical',
        badge: 'Crítico',
        label: 'Hotfix Crítico',
        severityLabel: 'Crítico',
        badgeClass: 'bg-red-50 text-red-700 ring-1 ring-inset ring-red-200',
        dotClass: 'bg-red-600',
    },
    high: {
        tier: 'high',
        badge: 'Estructural',
        label: 'Fix Estructural',
        severityLabel: 'Alto',
        badgeClass: 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-200',
        dotClass: 'bg-rose-500',
    },
    medium: {
        tier: 'medium',
        badge: 'Puntual',
        label: 'Fix Puntual',
        severityLabel: 'Medio',
        badgeClass: 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-200',
        dotClass: 'bg-amber-500',
    },
    low: {
        tier: 'low',
        badge: 'Micro-fix',
        label: 'Micro-fix',
        severityLabel: 'Bajo',
        badgeClass: 'bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-200',
        dotClass: 'bg-sky-500',
    },
};

export const normalizeAuditText = (value) => String(value ?? '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase();

const matchStandardPrefix = (firstLine, branch) => {
    const normalizedLine = normalizeAuditText(firstLine).trim();
    const prefixMatch = normalizedLine.match(/^(fix|hotfix|bugfix)(\([^)]+\))?!?:/i)
        || normalizedLine.match(/^fix\([^)]+\)/i);

    if (prefixMatch) {
        return prefixMatch[0].toLowerCase();
    }

    const normalizedBranch = normalizeAuditText(branch).trim();
    const branchMatch = normalizedBranch.match(/^(fix|hotfix|bugfix)\//i);

    if (branchMatch) {
        return `${branchMatch[1].toLowerCase()}/`;
    }

    return null;
};

export const isGenericCommitMessage = (message) => {
    const normalized = normalizeAuditText(message).trim();

    if (!normalized) {
        return false;
    }

    if (/^(?:feat|docs|style|refactor|perf|test|build|ci|chore)(?:\([^)]+\))?!?:/i.test(normalized)) {
        return false;
    }

    const tokens = normalized
        .replace(/[^a-z0-9\s]+/g, ' ')
        .trim()
        .split(/\s+/)
        .filter(Boolean);

    if (tokens.length === 0 || tokens.length > 6) {
        return false;
    }

    return tokens.some((token) => GENERIC_TERMS.includes(token));
};

export const matchesDiffFixCriteria = (diff) => {
    if (!diff || typeof diff !== 'object') {
        return false;
    }

    const files = Array.isArray(diff.files) ? diff.files : [];
    const stats = diff.stats ?? {};
    const totalLines = Number(stats.total ?? ((Number(stats.additions) || 0) + (Number(stats.deletions) || 0)));

    if (!Number.isFinite(totalLines) || totalLines <= 0 || totalLines > 80) {
        return false;
    }

    return files.some((file) => String(file?.status ?? '').toLowerCase() === 'modified');
};

/**
 * Dual Muse audit classifier supporting:
 * 1) Standard Conventional Commits syntax (`fix:`, `fix(...)`, `hotfix:`, `bugfix:`) -> `Estándar`
 * 2) Free-language correction keywords & issue-closing references -> `Lenguaje libre`
 * 3) Generic commit messages verified via diff (`status === 'modified'` and `stats.total <= 80`) -> `Detectado por diff` (`Por diff`)
 *
 * @param {{
 *   message?: string,
 *   title?: string,
 *   branch?: string,
 *   body?: string,
 *   labels?: Array<string|{ name?: string }>,
 *   state?: string,
 *   diff?: { files?: Array<{ filename?: string, status?: string }>, stats?: { total?: number, additions?: number, deletions?: number } }
 * }} item
 * @returns {{
 *   isFix: boolean,
 *   detectionMode: 'standard'|'free_text'|'diff'|null,
 *   detectionLabel: string|null,
 *   detectionBadge: string|null,
 *   needsDiffInspection: boolean,
 *   matchedRules: string[],
 *   closesIssues: number[]
 * }}
 */
export const classifyCommitOrPR = (item = {}) => {
    const primaryText = String(item.message ?? item.title ?? '').trim();
    const firstLine = primaryText.split('\n')[0].trim();
    const branch = String(item.branch ?? '').trim();

    const combined = [
        item.message ?? '',
        item.title ?? '',
        branch,
        item.body ?? '',
    ]
        .filter(Boolean)
        .join(' ');

    const normalized = normalizeAuditText(combined);

    const closesIssues = [];
    const closingRegex = /\b(?:closes|fixes|resuelve)\s*#\s*(\d+)/gi;
    let match = closingRegex.exec(normalized);

    while (match !== null) {
        closesIssues.push(Number(match[1]));
        match = closingRegex.exec(normalized);
    }

    const uniqueIssues = Array.from(new Set(closesIssues));

    // 1. Standard syntax detection
    const standardRule = matchStandardPrefix(firstLine, branch);

    if (standardRule) {
        return {
            isFix: true,
            detectionMode: 'standard',
            detectionLabel: DETECTION_META.standard.label,
            detectionBadge: DETECTION_META.standard.badge,
            needsDiffInspection: false,
            matchedRules: [standardRule],
            closesIssues: uniqueIssues,
        };
    }

    // 2. Free-language detection (case-insensitive & accent-stripped)
    const matchedRules = [];

    for (const keyword of FREE_TEXT_KEYWORDS) {
        if (normalized.includes(keyword)) {
            matchedRules.push(keyword);
        }
    }

    for (const pattern of CLOSING_PATTERNS) {
        if (normalized.includes(pattern)) {
            matchedRules.push(pattern);
        }
    }

    const labels = Array.isArray(item.labels) ? item.labels : [];
    const hasFixLabel = labels.some((label) => {
        const name = normalizeAuditText(typeof label === 'string' ? label : label?.name);

        return /(?:^|:|\b)(?:bug|fix|hotfix|bugfix|patch)(?:\b|$)/.test(name);
    });

    if (hasFixLabel && item.state === 'closed') {
        matchedRules.push('label:fix');
    }

    const uniqueRules = Array.from(new Set(matchedRules));

    if (uniqueRules.length > 0 || uniqueIssues.length > 0) {
        return {
            isFix: true,
            detectionMode: 'free_text',
            detectionLabel: DETECTION_META.free_text.label,
            detectionBadge: DETECTION_META.free_text.badge,
            needsDiffInspection: false,
            matchedRules: uniqueRules,
            closesIssues: uniqueIssues,
        };
    }

    // 3. Diff-based detection for generic commit messages
    if (isGenericCommitMessage(firstLine)) {
        if (!item.diff) {
            return {
                isFix: false,
                detectionMode: null,
                detectionLabel: null,
                detectionBadge: null,
                needsDiffInspection: true,
                matchedRules: [],
                closesIssues: [],
            };
        }

        if (matchesDiffFixCriteria(item.diff)) {
            return {
                isFix: true,
                detectionMode: 'diff',
                detectionLabel: DETECTION_META.diff.label,
                detectionBadge: DETECTION_META.diff.badge,
                needsDiffInspection: false,
                matchedRules: ['diff:modified<=80'],
                closesIssues: [],
            };
        }
    }

    return {
        isFix: false,
        detectionMode: null,
        detectionLabel: null,
        detectionBadge: null,
        needsDiffInspection: false,
        matchedRules: [],
        closesIssues: [],
    };
};

/**
 * Determines whether any touched file affects authentication, security, or root configuration.
 *
 * @param {string[]} filenames
 * @returns {boolean}
 */
export const touchesSensitiveOrRootConfig = (filenames = []) => {
    for (const rawName of filenames) {
        const path = String(rawName ?? '').replaceAll('\\', '/').replace(/^\/+/, '').trim();

        if (!path) {
            continue;
        }

        if (/(?:^|\/)(?:auth|login|oauth|sanctum|jwt|token|security|guardrail|policies|permissions|csrf|verify|middleware\/(?:api|muse|auth))/i.test(path)) {
            return true;
        }

        if (/^config\/(?:app|auth|cors|database|sanctum|services|session)\.php$/i.test(path)) {
            return true;
        }

        if (/^(?:\.env(?:\..+)?|composer\.(?:json|lock)|package(?:-lock)?\.json|vite\.config\.[jt]s|phpunit\.xml|bootstrap\/app\.php|dockerfile|docker-compose\.ya?ml|\.htaccess|vercel\.json|nginx\.conf)$/i.test(path)) {
            return true;
        }
    }

    return false;
};

/**
 * Classifies the impact/size of a detected bug fix according to Muse rules:
 * - Micro-fix (Bajo): 1 file and < 15 lines changed
 * - Fix Puntual (Medio): 1..3 files and 15..80 lines changed
 * - Fix Estructural (Alto): 4..8 files and 80..250 lines changed
 * - Hotfix Crítico (Crítico): > 8 files or > 250 lines changed, or touches auth/security/root config
 *
 * @param {{ filesCount: number, totalLines: number, filenames?: string[] }} stats
 * @returns {{ tier: 'critical'|'high'|'medium'|'low', badge: string, label: string, severity_label: string, touches_sensitive: boolean }}
 */
export const classifyFixImpact = ({ filesCount = 0, totalLines = 0, filenames = [] }) => {
    const count = Math.max(0, Number(filesCount) || 0);
    const lines = Math.max(0, Number(totalLines) || 0);
    const touchesSensitive = touchesSensitiveOrRootConfig(filenames);

    if (touchesSensitive || count > 8 || lines > 250) {
        return {
            tier: 'critical',
            badge: 'Crítico',
            label: 'Hotfix Crítico',
            severity_label: 'Crítico',
            touches_sensitive: touchesSensitive,
        };
    }

    if (count >= 4 || lines > 80) {
        return {
            tier: 'high',
            badge: 'Estructural',
            label: 'Fix Estructural',
            severity_label: 'Alto',
            touches_sensitive: false,
        };
    }

    if (count === 1 && lines < 15) {
        return {
            tier: 'low',
            badge: 'Micro-fix',
            label: 'Micro-fix',
            severity_label: 'Bajo',
            touches_sensitive: false,
        };
    }

    return {
        tier: 'medium',
        badge: 'Puntual',
        label: 'Fix Puntual',
        severity_label: 'Medio',
        touches_sensitive: false,
    };
};

export const summarizeImpactBreakdown = (fixes = []) => {
    const breakdown = {
        critical: 0,
        high: 0,
        medium: 0,
        low: 0,
    };

    for (const fix of fixes) {
        const tier = fix?.impact?.tier ?? 'medium';

        if (tier in breakdown) {
            breakdown[tier] += 1;
        }
    }

    return breakdown;
};
