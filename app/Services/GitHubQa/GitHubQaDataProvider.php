<?php

namespace App\Services\GitHubQa;

class GitHubQaDataProvider
{
    public const REPOSITORY = 'LuisFer-1609/muse-integration';

    public const REPOSITORY_URL = 'https://github.com/LuisFer-1609/muse-integration';

    public const ISSUES_URL = 'https://github.com/LuisFer-1609/muse-integration/issues';

    public const COMMITS_URL = 'https://github.com/LuisFer-1609/muse-integration/commits';

    public const PULLS_URL = 'https://github.com/LuisFer-1609/muse-integration/pulls';

    public const ISSUES_API_URL = 'https://api.github.com/repos/LuisFer-1609/muse-integration/issues';

    public const COMMITS_API_URL = 'https://api.github.com/repos/LuisFer-1609/muse-integration/commits';

    public const PULLS_API_URL = 'https://api.github.com/repos/LuisFer-1609/muse-integration/pulls';

    /**
     * Returns the initial GitHub QA payload used to render the navbar counter
     * and hydrate the QA & Bug Triage view with backup data when rate-limited/offline.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $issues = $this->fallbackIssues();
        $auditedFixes = $this->fallbackAuditedFixes();
        $consoleEntries = $this->initialConsoleEntries();

        $openCount = count(array_filter($issues, fn (array $issue): bool => $issue['state'] === 'open'));
        $closedCount = count(array_filter($issues, fn (array $issue): bool => $issue['state'] === 'closed'));
        $criticalHighCount = count(array_filter(
            $issues,
            fn (array $issue): bool => $issue['state'] === 'open' && in_array($issue['severity'], ['critical', 'high'], true)
        ));
        $resolvedTodayCount = count(array_filter(
            $issues,
            fn (array $issue): bool => $issue['state'] === 'closed' && ($issue['resolved_today'] ?? false)
        ));

        $impactBreakdown = [
            'critical' => 0,
            'high' => 0,
            'medium' => 0,
            'low' => 0,
        ];

        foreach ($auditedFixes as $fix) {
            $tier = $fix['impact']['tier'] ?? 'medium';

            if (array_key_exists($tier, $impactBreakdown)) {
                $impactBreakdown[$tier] += 1;
            }
        }

        return [
            'repository' => self::REPOSITORY,
            'repository_url' => self::REPOSITORY_URL,
            'issues_url' => self::ISSUES_URL,
            'commits_url' => self::COMMITS_URL,
            'pulls_url' => self::PULLS_URL,
            'issues_api_url' => self::ISSUES_API_URL,
            'commits_api_url' => self::COMMITS_API_URL,
            'pulls_api_url' => self::PULLS_API_URL,
            'summary' => [
                'open' => $openCount,
                'closed' => $closedCount,
                'critical_high' => $criticalHighCount,
                'duplicates_avoided' => 2,
                'prs_reviewed' => 3,
                'resolved_today' => $resolvedTodayCount,
                'detected_fixes' => count($auditedFixes),
                'impact_breakdown' => $impactBreakdown,
            ],
            'issues' => $issues,
            'audited_fixes' => $auditedFixes,
            'console' => $consoleEntries,
        ];
    }

    /**
     * Realistic fallback issues used only if the GitHub API hits rate-limit (403/429) or fails.
     *
     * @return list<array<string, mixed>>
     */
    private function fallbackIssues(): array
    {
        return [
            [
                'id' => 108,
                'title' => 'fix(dashboard): desincronización del badge de pestaña al alternar entre Finanzas y Messenger',
                'severity' => 'critical',
                'labels' => ['bug', 'severity:critical', 'area:dashboard', 'source:whatsapp'],
                'branch' => 'fix/108-dashboard-badge-sync',
                'state' => 'open',
                'url' => self::ISSUES_URL,
                'source' => 'whatsapp',
                'created_at' => '2026-12-07 15:18 UTC',
                'resolved_today' => false,
                'template' => [
                    'description' => 'Al alternar rápidamente entre las pestañas del header en el panel de MUSE, el contador numérico del selector mantiene un valor desfasado respecto al total vigente de eventos abiertos.',
                    'steps' => [
                        'Abrir /dashboard en la pestaña Finanzas con eventos activos en la cola.',
                        'Cambiar a Mensajes (Messenger) o Gestión de Bugs y cerrar un ticket desde la consola.',
                        'Observar el contador tipo pill en la barra de navegación superior.',
                    ],
                    'actual' => 'El badge de la pestaña conserva el conteo inicial renderizado por servidor hasta recargar manualmente la página.',
                    'expected' => 'El badge se sincroniza en tiempo real con el estado vigente de tickets abiertos sin requerir recarga completa.',
                ],
            ],
            [
                'id' => 107,
                'title' => 'fix(messenger): fallo al parsear comandos multilínea en MessengerInteractionProcessor',
                'severity' => 'high',
                'labels' => ['bug', 'severity:high', 'area:messenger', 'webhook'],
                'branch' => 'fix/107-multiline-webhook-parser',
                'state' => 'open',
                'url' => self::ISSUES_URL,
                'source' => 'whatsapp',
                'created_at' => '2026-12-07 14:42 UTC',
                'resolved_today' => false,
                'template' => [
                    'description' => 'Los mensajes recibidos vía webhook que contienen saltos de línea entre el prefijo del comando y el cuerpo del reporte no coinciden con la expresión de clasificación de Muse.',
                    'steps' => [
                        'Enviar un payload JSON al webhook con saltos de línea (\\n) después de BUG: o consulta de soporte.',
                        'Inspeccionar el procesamiento en MessengerInteractionProcessor y la respuesta registrada en /api/reportes.',
                        'Verificar los flags de guardrails aplicados al mensaje entrante.',
                    ],
                    'actual' => 'El parser trunca la segunda línea y clasifica el mensaje como texto libre sin extraer contexto técnico.',
                    'expected' => 'El normalizador preserva el cuerpo multilínea completo y conserva el comando y sus pasos para reproducir.',
                ],
            ],
            [
                'id' => 106,
                'title' => 'fix(reports): reintento concurrente en /api/reportes genera versión reemplazada inesperada',
                'severity' => 'high',
                'labels' => ['bug', 'severity:high', 'area:api', 'sync'],
                'branch' => 'fix/106-reportes-idempotency-retry',
                'state' => 'open',
                'url' => self::ISSUES_URL,
                'source' => 'whatsapp',
                'created_at' => '2026-12-07 12:15 UTC',
                'resolved_today' => false,
                'template' => [
                    'description' => 'Cuando un cliente reintenta el envío del mismo request_id por latencia de red, ReportNormalizer marca la entrega previa como reemplazada aunque el contenido sea idéntico.',
                    'steps' => [
                        'Enviar dos peticiones POST consecutivas a /api/reportes con el mismo request_id en menos de 500 ms.',
                        'Consultar la tabla de historial en /dashboard.',
                        'Revisar la columna Estado de ambos registros normalizados.',
                    ],
                    'actual' => 'Se muestran dos filas en el historial, una marcada como Reemplazada sin cambios reales en los montos.',
                    'expected' => 'Las entregas idénticas con el mismo request_id se consolidan de forma idempotente sin duplicar versiones.',
                ],
            ],
            [
                'id' => 105,
                'title' => 'fix(ui): filtro de movimientos no restaura el contador visible al limpiar búsqueda con Escape',
                'severity' => 'medium',
                'labels' => ['bug', 'severity:medium', 'area:ui'],
                'branch' => 'fix/105-movements-search-reset',
                'state' => 'open',
                'url' => self::ISSUES_URL,
                'source' => 'whatsapp',
                'created_at' => '2026-12-06 19:05 UTC',
                'resolved_today' => false,
                'template' => [
                    'description' => 'En la tabla de Movimientos de Finanzas, limpiar el campo de búsqueda mediante la tecla Escape en navegadores Chromium deja temporalmente el estado vacío visible.',
                    'steps' => [
                        'Ingresar un comercio inexistente en el campo "Buscar comercio" dentro de Finanzas.',
                        'Presionar la tecla Escape para vaciar el input type="search".',
                        'Revisar el badge de conteo junto a "Movimientos" y la fila vacía.',
                    ],
                    'actual' => 'Las filas reaparecen tras un segundo clic, pero el contador conserva el valor 0 hasta disparar otro evento.',
                    'expected' => 'El evento search/input actualiza de inmediato el conteo visible y oculta el mensaje de estado vacío.',
                ],
            ],
            [
                'id' => 104,
                'title' => 'fix(normalizer): mojibake residual en nombres de categorías con acentos desde clientes legacy',
                'severity' => 'low',
                'labels' => ['bug', 'severity:low', 'area:normalizer'],
                'branch' => 'fix/104-utf8-category-mojibake',
                'state' => 'open',
                'url' => self::ISSUES_URL,
                'source' => 'whatsapp',
                'created_at' => '2026-12-06 16:30 UTC',
                'resolved_today' => false,
                'template' => [
                    'description' => 'ReportNormalizer::repairUtf8Mojibake corrige textos en notas y mensajes de Messenger, pero las claves del arreglo de categorías no pasan por la misma normalización.',
                    'steps' => [
                        'Persistir un reporte con una clave de categoría doble-codificada como "CategorÃ­a" o "EducaciÃ³n".',
                        'Renderizar la tarjeta de Categorías y la gráfica doughnut en /dashboard.',
                        'Verificar las etiquetas mostradas en la leyenda y el tooltip.',
                    ],
                    'actual' => 'La clave conserva caracteres corruptos y no coincide con la paleta CATEGORY_COLORS.',
                    'expected' => 'Las claves de categorías se normalizan a UTF-8 válido antes de agrupar y asignar colores semánticos.',
                ],
            ],
            [
                'id' => 103,
                'title' => 'fix(muse): timeout en MuseClient omitía la respuesta de respaldo segura al webhook',
                'severity' => 'high',
                'labels' => ['bug', 'severity:high', 'area:muse', 'resolved:whatsapp'],
                'branch' => 'fix/103-muse-timeout-fallback',
                'state' => 'closed',
                'url' => self::ISSUES_URL,
                'source' => 'whatsapp',
                'created_at' => '2026-12-07 09:50 UTC',
                'resolved_today' => true,
                'template' => [
                    'description' => 'Cuando el proveedor de MUSE superaba los 12 segundos configurados, la excepción de conexión impedía devolver fallback_reply y registrar el motivo muse_timeout.',
                    'steps' => [
                        'Simular una latencia mayor a MUSE_HTTP_TIMEOUT en el endpoint configurado.',
                        'Enviar un mensaje entrante desde Messenger hacia el webhook local.',
                        'Revisar el registro generado en la pestaña Mensajes (Messenger).',
                    ],
                    'actual' => 'El job fallaba sin entregar una respuesta segura de respaldo al usuario final.',
                    'expected' => 'MuseClient captura el timeout, aplica fallback_reply y registra escalation_reason=muse_timeout.',
                ],
            ],
        ];
    }

    /**
     * Backup audited fixes classified with the exact unified Muse rules
     * (shown only while in cache/offline fallback mode).
     *
     * @return list<array<string, mixed>>
     */
    private function fallbackAuditedFixes(): array
    {
        $raw = [
            [
                'kind' => 'commit',
                'sha' => '9c4e21b8f0a1234567890abcdef1234567890abc',
                'message' => 'hotfix(auth): corrige validación de token en MuseApiToken y guardrails de webhook (closes #103)',
                'author' => 'LuisFer-1609',
                'date' => '2026-12-09 21:14 UTC',
                'url' => self::COMMITS_URL,
                'files' => [
                    'app/Http/Middleware/MuseApiToken.php',
                    'app/Services/Muse/MuseGuardrails.php',
                    'tests/Feature/MuseResponderEndpointTest.php',
                ],
                'additions' => 42,
                'deletions' => 18,
            ],
            [
                'kind' => 'commit',
                'sha' => '7f3a10d4e9b234567890abcdef1234567890def0',
                'message' => 'fix(messenger): solución a fallo de idempotencia y normalización en MessengerInteractionProcessor',
                'author' => 'LuisFer-1609',
                'date' => '2026-12-08 18:45 UTC',
                'url' => self::COMMITS_URL,
                'files' => [
                    'app/Services/Messenger/MessengerInteractionProcessor.php',
                    'app/Services/Messenger/MessengerIdempotency.php',
                    'app/Jobs/ProcessMessengerMessage.php',
                    'app/ReportNormalizer.php',
                    'tests/Feature/MessengerWebhookTest.php',
                ],
                'additions' => 98,
                'deletions' => 34,
            ],
            [
                'kind' => 'pr',
                'pr_number' => 14,
                'sha' => '4d8b55c1a2c34567890abcdef12345678901234a',
                'branch' => 'fix/105-movements-search-reset',
                'message' => 'PR #14 · fix(dashboard): arregla filtro de movimientos y actualización de contador visible',
                'author' => 'LuisFer-1609',
                'date' => '2026-12-07 16:20 UTC',
                'url' => self::PULLS_URL,
                'files' => [
                    'resources/js/dashboard.js',
                    'resources/views/dashboard.blade.php',
                ],
                'additions' => 31,
                'deletions' => 12,
            ],
            [
                'kind' => 'commit',
                'sha' => '2b19e7f3c4d4567890abcdef123456789056789b',
                'message' => 'patch(ui): corrección menor de alineación en badge del header',
                'author' => 'LuisFer-1609',
                'date' => '2026-12-06 14:10 UTC',
                'url' => self::COMMITS_URL,
                'files' => [
                    'resources/views/dashboard.blade.php',
                ],
                'additions' => 6,
                'deletions' => 4,
            ],
        ];

        return array_map(function (array $entry): array {
            $classification = GitHubQaAuditClassifier::classifyCommitOrPR([
                'message' => $entry['message'],
                'branch' => $entry['branch'] ?? null,
            ]);
            $totalLines = $entry['additions'] + $entry['deletions'];
            $impact = GitHubQaAuditClassifier::classifyFixImpact(
                count($entry['files']),
                $totalLines,
                $entry['files']
            );

            return [
                'kind' => $entry['kind'],
                'pr_number' => $entry['pr_number'] ?? null,
                'sha' => $entry['sha'],
                'short_sha' => substr($entry['sha'], 0, 7),
                'branch' => $entry['branch'] ?? null,
                'message' => $entry['message'],
                'author' => $entry['author'],
                'date' => $entry['date'],
                'url' => $entry['url'],
                'files_count' => count($entry['files']),
                'additions' => $entry['additions'],
                'deletions' => $entry['deletions'],
                'total_lines' => $totalLines,
                'stats_available' => true,
                'matched_rules' => $classification['matched_rules'],
                'closes_issues' => $classification['closes_issues'],
                'impact' => $impact,
            ];
        }, $raw);
    }

    /**
     * Initial live-console transcript illustrating the 4 WhatsApp → GitHub commands.
     *
     * @return list<array<string, mixed>>
     */
    private function initialConsoleEntries(): array
    {
        return [
            [
                'id' => 'cmd-5',
                'timestamp' => '15:18',
                'type' => 'BUG DIRECTO',
                'command' => 'BUG DIRECTO: fix(dashboard): desincronización del badge de pestaña al alternar entre Finanzas y Messenger',
                'status' => 'created',
                'status_label' => 'GitHub 201 · #108',
                'response' => 'Issue #108 creado en LuisFer-1609/muse-integration con severidad Crítica. Rama sugerida: fix/108-dashboard-badge-sync.',
            ],
            [
                'id' => 'cmd-4',
                'timestamp' => '15:04',
                'type' => 'BUG',
                'command' => 'BUG: el badge del header en dashboard no sincroniza al cambiar entre Finanzas y Messenger',
                'status' => 'duplicate',
                'status_label' => 'Duplicado evitado',
                'response' => 'Muse detectó 91% de similitud con #108 (abierto). Se evitó duplicar ticket y se vinculó el reporte como comentario.',
            ],
            [
                'id' => 'cmd-3',
                'timestamp' => '14:42',
                'type' => 'BUG',
                'command' => 'BUG: el webhook de Messenger falla al parsear mensajes multilínea con saltos de línea',
                'status' => 'created',
                'status_label' => 'GitHub 201 · #107',
                'response' => 'Triaje completado (severity:high). Creado #107 en LuisFer-1609/muse-integration · rama fix/107-multiline-webhook-parser.',
            ],
            [
                'id' => 'cmd-2',
                'timestamp' => '11:36',
                'type' => 'CERRAR BUG',
                'command' => 'CERRAR BUG #103 resuelto con fallback seguro en MuseClient',
                'status' => 'closed',
                'status_label' => 'GitHub 200 · Cerrado',
                'response' => 'Issue #103 cerrado en LuisFer-1609/muse-integration y etiquetado como resolved:whatsapp. KPI de bugs resueltos actualizado.',
            ],
            [
                'id' => 'cmd-1',
                'timestamp' => '10:15',
                'type' => 'ESTATUS BUGS',
                'command' => 'ESTATUS BUGS',
                'status' => 'status',
                'status_label' => 'Resumen activo',
                'response' => 'LuisFer-1609/muse-integration · 5 abiertos · 1 cerrado · 4 fixes detectados en commits/PRs · 2 duplicados evitados.',
            ],
        ];
    }
}
