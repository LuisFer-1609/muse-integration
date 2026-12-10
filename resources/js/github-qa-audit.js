export const FIX_KEYWORDS = [
    'fix',
    'hotfix',
    'bugfix',
    'patch',
    'arregl',
    'correg',
    'correcc',
    'solucion',
    'resuelv',
    'error',
    'fallo',
    'bug',
];

export const CLOSING_PATTERNS = [
    'closes #',
    'fixes #',
    'resuelve #',
];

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

/**
 * Centralized Muse audit rule to detect whether a commit or Pull Request is a Fix.
 *
 * @param {{ message?: string, title?: string, branch?: string, body?: string, labels?: string[], state?: string }} item
 * @returns {{ isFix: boolean, matchedRules: string[], closesIssues: number[] }}
 */
export const classifyCommitOrPR = (item = {}) => {
    const combined = [
        item.message ?? '',
        item.title ?? '',
        item.branch ?? '',
        item.body ?? '',
    ]
        .filter(Boolean)
        .join(' ');

    const normalized = normalizeAuditText(combined);
    const matchedRules = [];

    for (const keyword of FIX_KEYWORDS) {
        if (normalized.includes(keyword)) {
            matchedRules.push(keyword);
        }
    }

    const closesIssues = [];
    const closingRegex = /\b(?:closes|fixes|resuelve)\s*#\s*(\d+)/gi;
    let match = closingRegex.exec(normalized);

    while (match !== null) {
        closesIssues.push(Number(match[1]));
        match = closingRegex.exec(normalized);
    }

    for (const pattern of CLOSING_PATTERNS) {
        if (normalized.includes(pattern)) {
            matchedRules.push(pattern);
        }
    }

    const normalizedBranch = normalizeAuditText(item.branch ?? '');

    if (normalizedBranch.startsWith('fix/') && !matchedRules.includes('fix/')) {
        matchedRules.push('fix/');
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
    const uniqueIssues = Array.from(new Set(closesIssues));

    return {
        isFix: uniqueRules.length > 0 || uniqueIssues.length > 0,
        matchedRules: uniqueRules,
        closesIssues: uniqueIssues,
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

