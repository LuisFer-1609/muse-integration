<?php

namespace App\Services\GitHubQa;

class GitHubQaAuditClassifier
{
    /**
     * Free-language terms (accent-folded, lowercase) that classify a commit or PR as a Fix.
     *
     * @var list<string>
     */
    public const FREE_TEXT_KEYWORDS = [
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

    /**
     * Issue-closing reference patterns that classify a commit or PR as a Fix.
     *
     * @var list<string>
     */
    public const CLOSING_PATTERNS = [
        'closes #',
        'fixes #',
        'resuelve #',
    ];

    /**
     * Generic commit messages eligible for diff-based fix detection.
     *
     * @var list<string>
     */
    public const GENERIC_TERMS = [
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

    /**
     * Dual Muse audit classifier supporting:
     * 1) Standard Conventional Commit prefixes (`fix:`, `fix(...)`, `hotfix:`, `bugfix:`) -> `Estándar`
     * 2) Free-language correction keywords & issue-closing refs -> `Lenguaje libre`
     * 3) Generic messages verified via diff (`status === 'modified'` and `stats.total <= 80`) -> `Detectado por diff` (`Por diff`)
     *
     * @param  array{
     *     message?: ?string,
     *     title?: ?string,
     *     branch?: ?string,
     *     body?: ?string,
     *     diff?: ?array{
     *         files?: list<array{filename?: string, status?: string}>,
     *         stats?: array{total?: int, additions?: int, deletions?: int}
     *     }
     * }  $item
     * @return array{
     *     is_fix: bool,
     *     detection_mode: ?string,
     *     detection_label: ?string,
     *     detection_badge: ?string,
     *     needs_diff_inspection: bool,
     *     matched_rules: list<string>,
     *     closes_issues: list<int>
     * }
     */
    public static function classifyCommitOrPR(array $item): array
    {
        $primaryText = trim((string) ($item['message'] ?? $item['title'] ?? ''));
        $firstLine = trim(explode("\n", $primaryText)[0] ?? '');
        $branch = trim((string) ($item['branch'] ?? ''));

        $combined = implode(' ', array_filter([
            (string) ($item['message'] ?? ''),
            (string) ($item['title'] ?? ''),
            $branch,
            (string) ($item['body'] ?? ''),
        ]));

        $normalized = self::normalizeForMatching($combined);
        $closesIssues = self::extractClosedIssues($normalized);

        // 1. Standard syntax detection: fix:, fix(...), hotfix:, bugfix: (or standardized fix/ branch)
        $standardRule = self::matchStandardPrefix($firstLine, $branch);

        if ($standardRule !== null) {
            return [
                'is_fix' => true,
                'detection_mode' => 'standard',
                'detection_label' => 'Estándar',
                'detection_badge' => 'Estándar',
                'needs_diff_inspection' => false,
                'matched_rules' => [$standardRule],
                'closes_issues' => $closesIssues,
            ];
        }

        // 2. Free-language detection (case-insensitive & accent-stripped)
        $matchedRules = [];

        foreach (self::FREE_TEXT_KEYWORDS as $keyword) {
            if (str_contains($normalized, $keyword)) {
                $matchedRules[] = $keyword;
            }
        }

        foreach (self::CLOSING_PATTERNS as $pattern) {
            if (str_contains($normalized, $pattern)) {
                $matchedRules[] = $pattern;
            }
        }

        $matchedRules = array_values(array_unique($matchedRules));

        if ($matchedRules !== [] || $closesIssues !== []) {
            return [
                'is_fix' => true,
                'detection_mode' => 'free_text',
                'detection_label' => 'Lenguaje libre',
                'detection_badge' => 'Lenguaje libre',
                'needs_diff_inspection' => false,
                'matched_rules' => $matchedRules,
                'closes_issues' => $closesIssues,
            ];
        }

        // 3. Diff-based detection for generic commit messages
        $isGeneric = self::isGenericCommitMessage($firstLine);

        if ($isGeneric) {
            $diff = $item['diff'] ?? null;

            if (! is_array($diff)) {
                return [
                    'is_fix' => false,
                    'detection_mode' => null,
                    'detection_label' => null,
                    'detection_badge' => null,
                    'needs_diff_inspection' => true,
                    'matched_rules' => [],
                    'closes_issues' => [],
                ];
            }

            if (self::matchesDiffFixCriteria($diff)) {
                return [
                    'is_fix' => true,
                    'detection_mode' => 'diff',
                    'detection_label' => 'Detectado por diff',
                    'detection_badge' => 'Por diff',
                    'needs_diff_inspection' => false,
                    'matched_rules' => ['diff:modified<=80'],
                    'closes_issues' => [],
                ];
            }
        }

        return [
            'is_fix' => false,
            'detection_mode' => null,
            'detection_label' => null,
            'detection_badge' => null,
            'needs_diff_inspection' => false,
            'matched_rules' => [],
            'closes_issues' => [],
        ];
    }

    /**
     * Determines whether a commit message is generic (e.g., "cambios", "avances", "update", "actualización").
     */
    public static function isGenericCommitMessage(string $message): bool
    {
        $normalized = trim(self::normalizeForMatching($message));

        if ($normalized === '') {
            return false;
        }

        if (preg_match('/^(?:feat|docs|style|refactor|perf|test|build|ci|chore)(?:\([^)]+\))?!?:/i', $normalized) === 1) {
            return false;
        }

        $stripped = trim((string) preg_replace('/[^a-z0-9\s]+/', ' ', $normalized));
        $tokens = array_values(array_filter(explode(' ', $stripped)));

        if ($tokens === [] || count($tokens) > 6) {
            return false;
        }

        foreach (self::GENERIC_TERMS as $term) {
            if (in_array($term, $tokens, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Checks whether a generic commit's diff qualifies as a Fix:
     * modifies existing files (`status === 'modified'`) with `stats.total <= 80`.
     *
     * @param  array{
     *     files?: list<array{filename?: string, status?: string}>,
     *     stats?: array{total?: int, additions?: int, deletions?: int}
     * }  $diff
     */
    public static function matchesDiffFixCriteria(array $diff): bool
    {
        $files = $diff['files'] ?? [];
        $stats = $diff['stats'] ?? [];
        $totalLines = (int) ($stats['total'] ?? ((int) ($stats['additions'] ?? 0) + (int) ($stats['deletions'] ?? 0)));

        if ($totalLines <= 0 || $totalLines > 80) {
            return false;
        }

        foreach ($files as $file) {
            if (strtolower((string) ($file['status'] ?? '')) === 'modified') {
                return true;
            }
        }

        return false;
    }

    /**
     * Classifies the impact/size of a detected bug fix based on touched files,
     * total lines changed, and whether auth/security/root config files were modified.
     *
     * @param  list<string>  $filenames
     * @return array{
     *     tier: 'critical'|'high'|'medium'|'low',
     *     badge: string,
     *     label: string,
     *     severity_label: string,
     *     touches_sensitive: bool
     * }
     */
    public static function classifyFixImpact(int $filesCount, int $totalLines, array $filenames = []): array
    {
        $touchesSensitive = self::touchesSensitiveOrRootConfig($filenames);

        if ($touchesSensitive || $filesCount > 8 || $totalLines > 250) {
            return [
                'tier' => 'critical',
                'badge' => 'Crítico',
                'label' => 'Hotfix Crítico',
                'severity_label' => 'Crítico',
                'touches_sensitive' => $touchesSensitive,
            ];
        }

        if ($filesCount >= 4 || $totalLines > 80) {
            return [
                'tier' => 'high',
                'badge' => 'Estructural',
                'label' => 'Fix Estructural',
                'severity_label' => 'Alto',
                'touches_sensitive' => false,
            ];
        }

        if ($filesCount === 1 && $totalLines < 15) {
            return [
                'tier' => 'low',
                'badge' => 'Micro-fix',
                'label' => 'Micro-fix',
                'severity_label' => 'Bajo',
                'touches_sensitive' => false,
            ];
        }

        return [
            'tier' => 'medium',
            'badge' => 'Puntual',
            'label' => 'Fix Puntual',
            'severity_label' => 'Medio',
            'touches_sensitive' => false,
        ];
    }

    /**
     * Checks whether any modified file path involves authentication, security, or root configuration.
     *
     * @param  list<string>  $filenames
     */
    public static function touchesSensitiveOrRootConfig(array $filenames): bool
    {
        foreach ($filenames as $filename) {
            $path = ltrim(str_replace('\\', '/', trim($filename)), '/');

            if ($path === '') {
                continue;
            }

            if (preg_match('/(?:^|\/)(?:auth|login|oauth|sanctum|jwt|token|security|guardrail|policies|permissions|csrf|verify|middleware\/(?:api|muse|auth))/i', $path) === 1) {
                return true;
            }

            if (preg_match('/^config\/(?:app|auth|cors|database|sanctum|services|session)\.php$/i', $path) === 1) {
                return true;
            }

            if (preg_match('/^(?:\.env(?:\..+)?|composer\.(?:json|lock)|package(?:-lock)?\.json|vite\.config\.[jt]s|phpunit\.xml|bootstrap\/app\.php|dockerfile|docker-compose\.ya?ml|\.htaccess|vercel\.json|nginx\.conf)$/i', $path) === 1) {
                return true;
            }
        }

        return false;
    }

    private static function matchStandardPrefix(string $firstLine, string $branch): ?string
    {
        $normalizedLine = self::normalizeForMatching($firstLine);

        if (preg_match('/^(fix|hotfix|bugfix)(\([^)]+\))?!?:/i', $normalizedLine, $matches) === 1) {
            return strtolower($matches[0]);
        }

        if (preg_match('/^fix\([^)]+\)/i', $normalizedLine, $matches) === 1) {
            return strtolower($matches[0]);
        }

        $normalizedBranch = self::normalizeForMatching($branch);

        if (preg_match('/^(fix|hotfix|bugfix)\//i', $normalizedBranch, $matches) === 1) {
            return strtolower($matches[1]).'/';
        }

        return null;
    }

    /**
     * @return list<int>
     */
    private static function extractClosedIssues(string $normalized): array
    {
        $closesIssues = [];

        if (preg_match_all('/\b(?:closes|fixes|resuelve)\s*#\s*(\d+)/i', $normalized, $matches)) {
            foreach ($matches[1] as $issueNumber) {
                $closesIssues[] = (int) $issueNumber;
            }
        }

        return array_values(array_unique($closesIssues));
    }

    private static function normalizeForMatching(string $value): string
    {
        $folded = strtr($value, [
            'Á' => 'a',
            'É' => 'e',
            'Í' => 'i',
            'Ó' => 'o',
            'Ú' => 'u',
            'Ü' => 'u',
            'Ñ' => 'n',
            'á' => 'a',
            'é' => 'e',
            'í' => 'i',
            'ó' => 'o',
            'ú' => 'u',
            'ü' => 'u',
            'ñ' => 'n',
        ]);

        return function_exists('mb_strtolower')
            ? mb_strtolower($folded, 'UTF-8')
            : strtolower($folded);
    }
}
