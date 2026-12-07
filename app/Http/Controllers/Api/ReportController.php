<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Report;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReportController extends Controller
{
    public function index(): JsonResponse
    {
        $data = DB::table('reportes')->select('data')->get();

        return response()->json(['data' => $data], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'data' => ['required'],
        ]);

        $id = (string) Str::uuid();
        $payload = $validated['data'];

        if (is_array($payload)) {
            $report = Report::query()->create([
                'id' => $id,
                'data' => $payload,
            ]);

            return response()->json([
                'message' => 'Reporte creado exitosamente',
                'id' => $report->id,
            ], 201);
        }

        DB::table('reportes')->insert([
            'id' => $id,
            'data' => json_encode($payload),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Reporte creado exitosamente',
            'id' => $id,
        ], 201);
    }
}
