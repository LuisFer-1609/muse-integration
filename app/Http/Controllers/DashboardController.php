<?php

namespace App\Http\Controllers;

use App\ReportNormalizer;
use App\Services\GitHubQa\GitHubQaDataProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private const CATEGORY_COLORS = [
        'Servicios' => '#2563eb',
        'Despensa' => '#059669',
        'Comida' => '#d97706',
        'Entretenimiento' => '#7c3aed',
        'Escuela' => '#0891b2',
        'Salud' => '#dc2626',
        'Transporte' => '#4f46e5',
        'Compras' => '#475569',
    ];

    public function __construct(public GitHubQaDataProvider $githubQaProvider) {}

    public function __invoke(Request $request): View
    {
        $reports = ReportNormalizer::normalize(
            DB::table('reportes')->select('id', 'data', 'created_at')->get()
        );

        $financialReports = $reports
            ->reject(fn (array $report): bool => $report['is_messenger'])
            ->values();

        $messengerReports = $reports
            ->filter(fn (array $report): bool => $report['is_messenger'])
            ->reject(fn (array $report): bool => $report['is_superseded'])
            ->reverse()
            ->values();

        $requestedSection = strtolower((string) $request->query('vista', ''));

        if ($request->filled('reporte')) {
            $selected = $reports->firstWhere('row_id', $request->query('reporte'));
            abort_if($selected === null, 404);
            $activeSection = $selected['is_messenger'] ? 'mensajes' : 'finanzas';
        } elseif ($requestedSection === 'mensajes') {
            $activeSection = 'mensajes';
            $selected = $messengerReports->first();
        } elseif (in_array($requestedSection, ['github-qa', 'github_qa', 'github', 'qa'], true)) {
            $activeSection = 'github-qa';
            $selected = null;
        } else {
            $activeSection = 'finanzas';
            $selected = $financialReports->last();
        }

        $months = ReportNormalizer::months($reports);
        $hasFinancialCharts = $activeSection === 'finanzas' && $selected !== null && ! $selected['is_messenger'];

        return view('dashboard', [
            'activeSection' => $activeSection,
            'report' => $selected,
            'latestFinancialReport' => $financialReports->last(),
            'messengerReports' => $messengerReports,
            'messengerSummary' => [
                'total' => $messengerReports->count(),
                'answered' => $messengerReports->filter(fn (array $report): bool => ($report['messenger']['status'] ?? null) === 'answered')->count(),
                'escalated' => $messengerReports->filter(fn (array $report): bool => (bool) ($report['messenger']['escalated'] ?? false))->count(),
                'errors' => $messengerReports->filter(fn (array $report): bool => ! empty($report['messenger']['error']) || in_array($report['messenger']['status'] ?? '', ['muse_error', 'delivery_error', 'failed'], true))->count(),
            ],
            'history' => $financialReports->reverse()->values(),
            'months' => $months,
            'colors' => self::CATEGORY_COLORS,
            'githubQa' => $this->githubQaProvider->snapshot(),
            'charts' => ! $hasFinancialCharts ? null : [
                'weeks' => $selected['weeks'],
                'categories' => [
                    'labels' => array_keys($selected['categories']),
                    'values' => array_values($selected['categories']),
                    'colors' => array_map(fn (string $name): string => self::CATEGORY_COLORS[$name] ?? '#8b93a7', array_keys($selected['categories'])),
                ],
                'months' => [
                    'labels' => $months->map(fn (array $month): string => $month['report'] ? $month['label'] : $month['label'].' (sin reporte)')->all(),
                    'income' => $months->map(fn (array $month) => $month['report']['income'] ?? null)->all(),
                    'expenses' => $months->map(fn (array $month) => $month['report']['expenses'] ?? null)->all(),
                ],
            ],
        ]);
    }
}
