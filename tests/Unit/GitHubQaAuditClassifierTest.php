<?php

namespace Tests\Unit;

use App\Services\GitHubQa\GitHubQaAuditClassifier;
use PHPUnit\Framework\TestCase;

class GitHubQaAuditClassifierTest extends TestCase
{
    public function test_detects_fixes_across_all_keywords_and_issue_closing_references(): void
    {
        $fixCases = [
            ['message' => 'fix(ui): alinea badge de pestaña'],
            ['message' => 'Hotfix en producción para webhook'],
            ['message' => 'bugfix: evita duplicados en cola'],
            ['message' => 'patch de formato en tabla'],
            ['message' => 'Arregla contador al limpiar filtros'],
            ['message' => 'Corregido parseo de fechas'],
            ['message' => 'Corrección de etiquetas en móvil'],
            ['message' => 'Solución al timeout de Messenger'],
            ['message' => 'Resuelve problema de cache'],
            ['message' => 'Evita error 500 al abrir reporte'],
            ['message' => 'Mitiga fallo de red al sincronizar'],
            ['message' => 'Elimina bug visual en gráfica'],
            ['message' => 'Ajuste menor (closes #42)'],
            ['message' => 'Actualiza vista (fixes #108)'],
            ['message' => 'Cambio solicitado (resuelve #7)'],
            ['title' => 'Actualización de dashboard', 'branch' => 'fix/header-counter'],
        ];

        foreach ($fixCases as $case) {
            $result = GitHubQaAuditClassifier::classifyCommitOrPR($case);
            $this->assertTrue($result['is_fix'], 'Expected fix detection for: '.json_encode($case));
        }

        $nonFix = GitHubQaAuditClassifier::classifyCommitOrPR([
            'message' => 'feat(dashboard): agrega nueva gráfica de comparativo mensual',
            'branch' => 'feat/monthly-chart',
        ]);

        $this->assertFalse($nonFix['is_fix']);
        $this->assertSame([], $nonFix['matched_rules']);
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

