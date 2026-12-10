<?php

namespace Tests\Unit;

use App\Services\GitHubQa\GitHubQaAuditClassifier;
use PHPUnit\Framework\TestCase;

class GitHubQaAuditClassifierTest extends TestCase
{
    public function test_classifies_standard_conventional_commit_fixes(): void
    {
        $standardCases = [
            ['message' => 'fix: alinea badge de pestaña'],
            ['message' => 'fix(ui): corrige contador de bugs'],
            ['message' => 'fix(auth)!: valida token de API'],
            ['message' => 'hotfix: timeout en webhook de Messenger'],
            ['message' => 'bugfix: evita duplicados en cola'],
            ['title' => 'Actualización de dashboard', 'branch' => 'fix/header-counter'],
        ];

        foreach ($standardCases as $case) {
            $result = GitHubQaAuditClassifier::classifyCommitOrPR($case);

            $this->assertTrue($result['is_fix'], 'Expected standard fix for: '.json_encode($case));
            $this->assertSame('standard', $result['detection_mode']);
            $this->assertSame('Estándar', $result['detection_label']);
            $this->assertSame('Estándar', $result['detection_badge']);
        }
    }

    public function test_classifies_free_language_fixes_without_prefix_and_accent_insensitive(): void
    {
        $freeLanguageCases = [
            ['message' => 'Arregla contador al limpiar filtros'],
            ['message' => 'Corregido parseo de fechas'],
            ['message' => 'Corrección de etiquetas en móvil'],
            ['message' => 'Solución al timeout de Messenger'],
            ['message' => 'Resuelve problema de cache'],
            ['message' => 'Ajuste en márgenes del tablero'],
            ['message' => 'Validación de payload entrante'],
            ['message' => 'Evita error 500 al abrir reporte'],
            ['message' => 'Mitiga fallo de red al sincronizar'],
            ['message' => 'Fallaba al cargar los commits recientes'],
            ['message' => 'Elimina bug visual en gráfica'],
            ['message' => 'Typo en etiqueta del header'],
            ['message' => 'Ya quedó el enlace al repositorio'],
            ['message' => 'Ya funciona el filtro de severidad'],
            ['message' => 'Faltaba cerrar el acordeón'],
            ['message' => 'Parche temporal para webhooks'],
            ['message' => 'Evitar doble envío de formularios'],
            ['message' => 'Ajuste menor (closes #42)'],
            ['message' => 'Actualiza vista (fixes #108)'],
        ];

        foreach ($freeLanguageCases as $case) {
            $result = GitHubQaAuditClassifier::classifyCommitOrPR($case);

            $this->assertTrue($result['is_fix'], 'Expected free-language fix for: '.json_encode($case));
            $this->assertSame('free_text', $result['detection_mode']);
            $this->assertSame('Lenguaje libre', $result['detection_label']);
            $this->assertSame('Lenguaje libre', $result['detection_badge']);
        }
    }

    public function test_classifies_generic_commits_via_diff_only_when_modified_and_within_80_lines(): void
    {
        foreach (['cambios', 'avances', 'update', 'actualización'] as $genericMessage) {
            $pending = GitHubQaAuditClassifier::classifyCommitOrPR(['message' => $genericMessage]);
            $this->assertFalse($pending['is_fix']);
            $this->assertTrue($pending['needs_diff_inspection']);

            $detected = GitHubQaAuditClassifier::classifyCommitOrPR([
                'message' => $genericMessage,
                'diff' => [
                    'files' => [
                        ['filename' => 'resources/views/dashboard.blade.php', 'status' => 'modified'],
                    ],
                    'stats' => ['total' => 18, 'additions' => 12, 'deletions' => 6],
                ],
            ]);

            $this->assertTrue($detected['is_fix']);
            $this->assertSame('diff', $detected['detection_mode']);
            $this->assertSame('Detectado por diff', $detected['detection_label']);
            $this->assertSame('Por diff', $detected['detection_badge']);
        }

        // Generic commit exceeding 80 lines is NOT classified as a diff-fix
        $tooLarge = GitHubQaAuditClassifier::classifyCommitOrPR([
            'message' => 'cambios',
            'diff' => [
                'files' => [
                    ['filename' => 'resources/views/dashboard.blade.php', 'status' => 'modified'],
                ],
                'stats' => ['total' => 120, 'additions' => 100, 'deletions' => 20],
            ],
        ]);
        $this->assertFalse($tooLarge['is_fix']);

        // Generic commit that only adds brand-new files is NOT classified as a diff-fix
        $onlyAdded = GitHubQaAuditClassifier::classifyCommitOrPR([
            'message' => 'avances',
            'diff' => [
                'files' => [
                    ['filename' => 'docs/notes.md', 'status' => 'added'],
                ],
                'stats' => ['total' => 25, 'additions' => 25, 'deletions' => 0],
            ],
        ]);
        $this->assertFalse($onlyAdded['is_fix']);

        // Standard feature commit is never treated as generic or fix
        $nonFix = GitHubQaAuditClassifier::classifyCommitOrPR([
            'message' => 'feat(dashboard): agrega nueva gráfica de comparativo mensual',
            'branch' => 'feat/monthly-chart',
        ]);
        $this->assertFalse($nonFix['is_fix']);
        $this->assertFalse($nonFix['needs_diff_inspection']);
    }

    public function test_classifies_fix_impact_tiers_including_sensitive_and_root_config_files(): void
    {
        $micro = GitHubQaAuditClassifier::classifyFixImpact(1, 10, ['resources/views/dashboard.blade.php']);
        $this->assertSame('low', $micro['tier']);
        $this->assertSame('Micro-fix', $micro['badge']);

        $puntual = GitHubQaAuditClassifier::classifyFixImpact(2, 45, ['resources/js/dashboard.js', 'resources/views/dashboard.blade.php']);
        $this->assertSame('medium', $puntual['tier']);
        $this->assertSame('Puntual', $puntual['badge']);

        $estructural = GitHubQaAuditClassifier::classifyFixImpact(5, 130, [
            'app/ReportNormalizer.php',
            'app/Http/Controllers/DashboardController.php',
            'resources/views/dashboard.blade.php',
            'resources/js/dashboard.js',
            'tests/Feature/DashboardTest.php',
        ]);
        $this->assertSame('high', $estructural['tier']);
        $this->assertSame('Estructural', $estructural['badge']);

        $criticalByVolume = GitHubQaAuditClassifier::classifyFixImpact(9, 280, ['resources/js/a.js']);
        $this->assertSame('critical', $criticalByVolume['tier']);
        $this->assertSame('Crítico', $criticalByVolume['badge']);

        $criticalByAuth = GitHubQaAuditClassifier::classifyFixImpact(1, 4, ['app/Http/Middleware/MuseApiToken.php']);
        $this->assertSame('critical', $criticalByAuth['tier']);
        $this->assertTrue($criticalByAuth['touches_sensitive']);

        $criticalByRootConfig = GitHubQaAuditClassifier::classifyFixImpact(1, 3, ['composer.json']);
        $this->assertSame('critical', $criticalByRootConfig['tier']);
        $this->assertTrue($criticalByRootConfig['touches_sensitive']);
    }
}
