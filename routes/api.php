<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::middleware('api.token')->group(function () {
    Route::get('/reportes', function() {
        $data = DB::table('reportes')->select('data')->get();
        return response()->json(['data' => $data], 200);
    });

    Route::post('/reportes', function(Request $request) {
        $data = $request->input('data');
        DB::table('reportes')->insert([
            'id' => (string) Str::uuid(),
            'data' => json_encode($data),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return response()->json(['message' => 'Reporte creado exitosamente'], 201);
    });
});