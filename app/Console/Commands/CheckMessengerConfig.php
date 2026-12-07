<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Throwable;

class CheckMessengerConfig extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'messenger:check-config';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Verifica la configuración de Messenger/MUSE, tablas de base de datos y rutas API sin exponer secretos.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $hasFailure = false;

        $this->newLine();
        $this->info('Diagnóstico de integración Messenger ↔ MUSE ↔ /api/reportes');

        $configRows = $this->checkConfig($hasFailure);
        $this->newLine();
        $this->line('<comment>1. Variables de configuración</comment>');
        $this->table(['Variable / Ajuste', 'Estado', 'Detalle'], $configRows);

        $databaseRows = $this->checkDatabase($hasFailure);
        $this->newLine();
        $this->line('<comment>2. Base de datos y tablas</comment>');
        $this->table(['Verificación', 'Estado', 'Detalle'], $databaseRows);

        $routeRows = $this->checkRoutes($hasFailure);
        $this->newLine();
        $this->line('<comment>3. Rutas API registradas</comment>');
        $this->table(['Ruta', 'Estado', 'Nombre'], $routeRows);

        $this->newLine();

        if ($hasFailure) {
            $this->error('Diagnóstico incompleto: faltan variables requeridas, tablas o rutas.');

            return self::FAILURE;
        }

        $this->info('Todo listo: configuración, base de datos y rutas API verificadas.');

        return self::SUCCESS;
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function checkConfig(bool &$hasFailure): array
    {
        $rows = [];

        $apiToken = trim((string) config('app.api_token', ''));
        $rows[] = $this->requiredCheck(
            label: 'API_TOKEN',
            passed: $apiToken !== '',
            okDetail: 'Definida (valor oculto)',
            failDetail: 'Requerida para proteger GET/POST /api/reportes',
            hasFailure: $hasFailure,
        );

        $verifyToken = trim((string) config('services.messenger.verify_token', ''));
        $rows[] = $this->requiredCheck(
            label: 'MESSENGER_VERIFY_TOKEN',
            passed: $verifyToken !== '',
            okDetail: 'Definida (valor oculto)',
            failDetail: 'Requerida para verificación GET del webhook en Meta',
            hasFailure: $hasFailure,
        );

        $pageToken = trim((string) config('services.messenger.page_access_token', ''));
        $rows[] = $this->requiredCheck(
            label: 'MESSENGER_PAGE_ACCESS_TOKEN',
            passed: $pageToken !== '',
            okDetail: 'Definida (valor oculto)',
            failDetail: 'Requerida para responder vía Facebook Graph Send API',
            hasFailure: $hasFailure,
        );

        $appSecret = trim((string) config('services.messenger.app_secret', ''));
        $rows[] = [
            'MESSENGER_APP_SECRET',
            $appSecret !== '' ? 'OK' : 'OPCIONAL',
            $appSecret !== ''
                ? 'Definida (firma X-Hub-Signature-256 activa)'
                : 'Vacía (firma HMAC desactivada; recomendada al conectar con Meta)',
        ];

        $graphUrl = trim((string) config('services.messenger.graph_api_url', ''));
        $graphVersion = trim((string) config('services.messenger.graph_api_version', ''));
        $graphReady = $graphUrl !== '' && str_starts_with($graphUrl, 'http') && $graphVersion !== '';
        $rows[] = $this->requiredCheck(
            label: 'MESSENGER_GRAPH_API_URL / VERSION',
            passed: $graphReady,
            okDetail: "{$graphUrl} ({$graphVersion})",
            failDetail: 'Configura URL base y versión de Graph API (ej. v21.0)',
            hasFailure: $hasFailure,
        );

        $museUrl = trim((string) config('services.muse.endpoint', ''));
        $museHost = $museUrl !== '' ? (parse_url($museUrl, PHP_URL_HOST) ?: 'configurada') : '';
        $rows[] = $this->requiredCheck(
            label: 'MUSE_API_URL',
            passed: $museUrl !== '' && str_starts_with($museUrl, 'http'),
            okDetail: "Endpoint configurado ({$museHost})",
            failDetail: 'Requerida para consultar a MUSE',
            hasFailure: $hasFailure,
        );

        $museKey = trim((string) config('services.muse.api_key', ''));
        $rows[] = [
            'MUSE_API_KEY',
            $museKey !== '' ? 'OK' : 'OPCIONAL',
            $museKey !== ''
                ? 'Definida (valor oculto)'
                : 'Vacía (solo requerida si tu endpoint de MUSE exige Bearer token)',
        ];

        $reportsUrl = trim((string) config('services.reports_api.url', ''));
        if ($reportsUrl === '') {
            $rows[] = [
                'REPORTS_API_URL',
                'OK',
                'Modo despacho interno -> POST /api/reportes local',
            ];
        } else {
            $reportsHost = parse_url($reportsUrl, PHP_URL_HOST) ?: 'URL inválida';
            $validUrl = str_starts_with($reportsUrl, 'http');
            $rows[] = $this->requiredCheck(
                label: 'REPORTS_API_URL',
                passed: $validUrl,
                okDetail: "Modo HTTP externo -> {$reportsHost}",
                failDetail: 'Debe iniciar con http:// o https:// o dejarse vacía para modo interno',
                hasFailure: $hasFailure,
            );
        }

        $reportsToken = trim((string) (config('services.reports_api.token') ?: config('app.api_token', '')));
        $rows[] = $this->requiredCheck(
            label: 'REPORTS_API_TOKEN',
            passed: $reportsToken !== '',
            okDetail: 'Definida (valor oculto)',
            failDetail: 'Requerida para cabecera Api-Token hacia POST /api/reportes',
            hasFailure: $hasFailure,
        );

        return $rows;
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function checkDatabase(bool &$hasFailure): array
    {
        $rows = [];
        $connectionName = (string) config('database.default');

        try {
            $connection = DB::connection($connectionName);
            $connection->getPdo();
            $driver = $connection->getDriverName();

            $rows[] = [
                'Conexión BD',
                'OK',
                "Conexión activa ({$connectionName} / {$driver})",
            ];
        } catch (Throwable $exception) {
            $hasFailure = true;

            return [
                ['Conexión BD', 'FALTA', 'No se pudo conectar: '.$exception->getMessage()],
                ['Tabla reportes', 'FALTA', 'Sin conexión a base de datos'],
                ['Tabla messenger_processed_messages', 'FALTA', 'Sin conexión a base de datos'],
            ];
        }

        $rows[] = $this->requiredCheck(
            label: 'Tabla reportes',
            passed: Schema::hasTable('reportes'),
            okDetail: 'Presente y accesible',
            failDetail: 'Ejecuta php artisan migrate',
            hasFailure: $hasFailure,
        );

        $rows[] = $this->requiredCheck(
            label: 'Tabla messenger_processed_messages',
            passed: Schema::hasTable('messenger_processed_messages'),
            okDetail: 'Presente y accesible (idempotencia por message.mid)',
            failDetail: 'Ejecuta php artisan migrate',
            hasFailure: $hasFailure,
        );

        return $rows;
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function checkRoutes(bool &$hasFailure): array
    {
        $expectedRoutes = [
            ['GET', 'api/webhooks/messenger'],
            ['POST', 'api/webhooks/messenger'],
            ['POST', 'api/muse/responder'],
            ['GET', 'api/reportes'],
            ['POST', 'api/reportes'],
        ];

        $registered = collect(Route::getRoutes()->getRoutes());
        $rows = [];

        foreach ($expectedRoutes as [$method, $uri]) {
            /** @var ?RoutingRoute $match */
            $match = $registered->first(function (RoutingRoute $route) use ($method, $uri): bool {
                return trim($route->uri(), '/') === $uri && in_array($method, $route->methods(), true);
            });

            $rows[] = $this->requiredCheck(
                label: "{$method} /{$uri}",
                passed: $match !== null,
                okDetail: $match?->getName() ?: 'Activa',
                failDetail: 'Ruta no registrada en routes/api.php',
                hasFailure: $hasFailure,
            );
        }

        return $rows;
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function requiredCheck(
        string $label,
        bool $passed,
        string $okDetail,
        string $failDetail,
        bool &$hasFailure,
    ): array {
        if (! $passed) {
            $hasFailure = true;
        }

        return [
            $label,
            $passed ? 'OK' : 'FALTA',
            $passed ? $okDetail : $failDetail,
        ];
    }
}
