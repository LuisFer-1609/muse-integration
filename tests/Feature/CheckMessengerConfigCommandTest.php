<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class CheckMessengerConfigCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_check_config_succeeds_when_required_settings_tables_and_routes_are_ready_without_leaking_secrets(): void
    {
        Config::set('app.api_token', 'secret-api-token-value');
        Config::set('services.reports_api.token', 'secret-reports-token-value');
        Config::set('services.reports_api.url', null);
        Config::set('services.messenger.verify_token', 'secret-verify-token-value');
        Config::set('services.messenger.page_access_token', 'secret-page-access-token-value');
        Config::set('services.messenger.app_secret', 'secret-app-secret-value');
        Config::set('services.messenger.graph_api_url', 'https://graph.facebook.com');
        Config::set('services.messenger.graph_api_version', 'v21.0');
        Config::set('services.muse.endpoint', 'https://muse.internal.test/v1/chat');
        Config::set('services.muse.api_key', 'secret-muse-api-key-value');

        $this->artisan('messenger:check-config')
            ->expectsOutputToContain('Todo listo: configuración, base de datos y rutas API verificadas.')
            ->expectsOutputToContain('Modo despacho interno -> POST /api/reportes local')
            ->expectsOutputToContain('GET /api/webhooks/messenger')
            ->expectsOutputToContain('POST /api/webhooks/messenger')
            ->expectsOutputToContain('POST /api/muse/responder')
            ->expectsOutputToContain('POST /api/reportes')
            ->doesntExpectOutputToContain('secret-api-token-value')
            ->doesntExpectOutputToContain('secret-reports-token-value')
            ->doesntExpectOutputToContain('secret-verify-token-value')
            ->doesntExpectOutputToContain('secret-page-access-token-value')
            ->doesntExpectOutputToContain('secret-app-secret-value')
            ->doesntExpectOutputToContain('secret-muse-api-key-value')
            ->assertExitCode(0);
    }

    public function test_check_config_reports_external_reports_api_mode_when_url_is_set(): void
    {
        Config::set('app.api_token', 'secret-api-token');
        Config::set('services.reports_api.token', 'secret-api-token');
        Config::set('services.reports_api.url', 'https://muse.exoasistent.com/api/reportes');
        Config::set('services.messenger.verify_token', 'verify-token');
        Config::set('services.messenger.page_access_token', 'page-token');
        Config::set('services.messenger.graph_api_url', 'https://graph.facebook.com');
        Config::set('services.messenger.graph_api_version', 'v21.0');
        Config::set('services.muse.endpoint', 'https://muse.internal.test/v1/chat');

        $this->artisan('messenger:check-config')
            ->expectsOutputToContain('Modo HTTP externo -> muse.exoasistent.com')
            ->assertExitCode(0);
    }

    public function test_check_config_fails_when_required_variables_are_missing(): void
    {
        Config::set('app.api_token', 'valid-token-should-stay-hidden');
        Config::set('services.reports_api.token', 'valid-token-should-stay-hidden');
        Config::set('services.messenger.verify_token', '');
        Config::set('services.messenger.page_access_token', '');
        Config::set('services.messenger.app_secret', '');
        Config::set('services.muse.endpoint', '');

        $this->artisan('messenger:check-config')
            ->expectsOutputToContain('FALTA')
            ->expectsOutputToContain('OPCIONAL')
            ->expectsOutputToContain('Diagnóstico incompleto')
            ->doesntExpectOutputToContain('valid-token-should-stay-hidden')
            ->assertExitCode(1);
    }
}
