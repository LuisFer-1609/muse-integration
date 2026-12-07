<?php

namespace App\Services\Reports;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class ReportApiClient
{
    public function __construct(
        private readonly Application $app,
        private readonly Kernel $kernel,
    ) {}

    /**
     * Persists a normalized report through the `POST /api/reportes` contract
     * (`Api-Token`, `Content-Type: application/json`, `Accept: application/json`, body wrapped in `data`).
     *
     * @param  array<string, mixed>  $reportData
     */
    public function store(array $reportData): ReportPersistResult
    {
        $token = trim((string) (config('services.reports_api.token') ?: config('app.api_token', '')));
        $externalUrl = trim((string) config('services.reports_api.url', ''));

        if ($token === '') {
            Log::warning('Reports API token is empty; POST /api/reportes may reject the request.', [
                'request_id' => $reportData['request_id'] ?? null,
                'mode' => $externalUrl !== '' ? 'external' : 'internal',
            ]);
        }

        if ($externalUrl !== '') {
            return $this->sendExternal($externalUrl, $token, $reportData);
        }

        return $this->dispatchInternal($token, $reportData);
    }

    /**
     * Sends the normalized report to an external Reports API endpoint (e.g. https://muse.exoasistent.com/api/reportes).
     *
     * @param  array<string, mixed>  $reportData
     */
    private function sendExternal(string $url, string $token, array $reportData): ReportPersistResult
    {
        $timeout = max(1, (int) config('services.reports_api.timeout', 10));

        try {
            $response = Http::withHeaders([
                'Api-Token' => $token,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ])
                ->asJson()
                ->timeout($timeout)
                ->post($url, ['data' => $reportData]);

            if ($response->successful()) {
                $reportId = $response->json('id');

                return new ReportPersistResult(
                    stored: true,
                    reportId: is_string($reportId) ? $reportId : null,
                    statusCode: $response->status(),
                );
            }

            $error = 'Reports API returned HTTP '.$response->status();
            Log::error('Failed to persist report via external Reports API.', [
                'host' => parse_url($url, PHP_URL_HOST),
                'status' => $response->status(),
                'response_excerpt' => Str::limit(trim($response->body()), 200),
                'request_id' => $reportData['request_id'] ?? null,
            ]);

            return new ReportPersistResult(
                stored: false,
                statusCode: $response->status(),
                error: $error,
            );
        } catch (Throwable $exception) {
            Log::error('Exception while persisting report via external Reports API.', [
                'host' => parse_url($url, PHP_URL_HOST),
                'error' => $exception->getMessage(),
                'request_id' => $reportData['request_id'] ?? null,
            ]);

            return new ReportPersistResult(
                stored: false,
                error: $exception->getMessage(),
            );
        }
    }

    /**
     * Dispatches an internal POST `/api/reportes` request so the full route and `ApiToken`
     * middleware execute without deadlocking single-threaded dev servers.
     *
     * @param  array<string, mixed>  $reportData
     */
    private function dispatchInternal(string $token, array $reportData): ReportPersistResult
    {
        $previousRequest = $this->app->bound('request') ? $this->app->make('request') : null;

        try {
            $body = json_encode(['data' => $reportData], JSON_THROW_ON_ERROR);

            $subRequest = Request::create(
                uri: '/api/reportes',
                method: 'POST',
                parameters: [],
                cookies: [],
                files: [],
                server: [
                    'CONTENT_TYPE' => 'application/json',
                    'HTTP_ACCEPT' => 'application/json',
                    'HTTP_API_TOKEN' => $token,
                ],
                content: $body,
            );

            $response = $this->kernel->handle($subRequest);
            $statusCode = $response->getStatusCode();
            $decoded = json_decode((string) $response->getContent(), true);
            $reportId = is_array($decoded) && is_string($decoded['id'] ?? null) ? $decoded['id'] : null;

            if ($statusCode >= 200 && $statusCode < 300) {
                return new ReportPersistResult(
                    stored: true,
                    reportId: $reportId,
                    statusCode: $statusCode,
                );
            }

            Log::error('Internal POST /api/reportes failed.', [
                'status' => $statusCode,
                'request_id' => $reportData['request_id'] ?? null,
            ]);

            return new ReportPersistResult(
                stored: false,
                statusCode: $statusCode,
                error: 'Internal POST /api/reportes returned HTTP '.$statusCode,
            );
        } catch (Throwable $exception) {
            Log::error('Exception during internal POST /api/reportes.', [
                'error' => $exception->getMessage(),
                'request_id' => $reportData['request_id'] ?? null,
            ]);

            return new ReportPersistResult(
                stored: false,
                error: $exception->getMessage(),
            );
        } finally {
            if ($previousRequest !== null) {
                $this->app->instance('request', $previousRequest);
                Facade::clearResolvedInstance('request');
            }
        }
    }
}
