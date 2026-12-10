<?php

namespace App\Services\GitHubQa;

class GitHubQaAuditClassifier
{
    /**
     * Keywords that classify a commit, PR title, or branch name as a Fix.
     *
     * @var list<string>
     */
    public const FIX_KEYWORDS = [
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
     * Unified Muse audit rule to determine whether a commit or PR is a Fix.
     *
     * @param  array{message?: ?string, title?: ?string, branch?: ?string, body?: ?string}  $item
     * @return array{is_fix: bool, matched_rules: list<string>, closes_issues: list<int>}
     */
    public static function classifyCommitOrPR(array $item): array
    {
        $combined = implode(' ', array_filter([
            (string) ($item['message'] ?? ''),
            (string) ($item['title'] ?? ''),
            (string) ($item['branch'] ?? ''),
            (string) ($item['body'] ?? ''),
        ]));

        $normalized = self::normalizeForMatching($combined);
        $matchedRules = [];

        foreach (self::FIX_KEYWORDS as $keyword) {
            if (str_contains($normalized, $keyword)) {
                $matchedRules[] = $keyword;
            }
        }

        $closesIssues = [];

        if (preg_match_all('/\b(?:closes|fixes|resuelve)\s*#\s*(\d+)/i', $normalized, $matches)) {
            foreach ($matches[1] as $issueNumber) {
                $closesIssues[] = (int) $issueNumber;
            }
        }

        foreach (self::CLOSING_PATTERNS as $pattern) {
            if (str_contains($normalized, $pattern)) {
                $matchedRules[] = $pattern;
            }
        }

        $matchedRules = array_values(array_unique($matchedRules));
        $closesIssues = array_values(array_unique($closesIssues));

        return [
            'is_fix' => $matchedRules !== [] || $closesIssues !== [],
            'matched_rules' => $matchedRules,
            'closes_issues' => $closesIssues,
        ];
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

