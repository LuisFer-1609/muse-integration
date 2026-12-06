<?php

namespace App\Http\Controllers;

use App\ReportNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private const CATEGORY_COLORS = [
        'Servicios' => '#3987e5',
        'Despensa' => '#008300',
        'Comida' => '#d55181',
        'Entretenimiento' => '#c98500',
        'Escuela' => '#199e70',
        'Salud' => '#d95926',
        'Transporte' => '#9085e9',
        'Compras' => '#e66767',
    ];

    public function __invoke(Request $request): View
    {
        $reports = ReportNormalizer::normalize(
            DB::table('reportes')->select('id', 'data', 'created_at')->get()
        );

        $selected = $request->filled('reporte')
            ? $reports->firstWhere('row_id', $request->query('reporte'))
            : $reports->last();

        abort_if($request->filled('reporte') && $selected === null, 404);

        $months = ReportNormalizer::months($reports);

        return view('dashboard', [
            'report' => $selected,
            'history' => $reports->reverse()->values(),
            'months' => $months,
            'colors' => self::CATEGORY_COLORS,
            'charts' => $selected === null ? null : [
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
