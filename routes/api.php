<?php

use App\Http\Controllers\Api\MessengerWebhookController;
use App\Http\Controllers\Api\MuseResponderController;
use App\Http\Controllers\Api\ReportController;
use Illuminate\Support\Facades\Route;

Route::middleware('api.token')->group(function (): void {
    Route::get('/reportes', [ReportController::class, 'index'])->name('api.reportes.index');
    Route::post('/reportes', [ReportController::class, 'store'])->name('api.reportes.store');
});

Route::middleware('muse.token')->group(function (): void {
    Route::post('/muse/responder', [MuseResponderController::class, 'respond'])->name('api.muse.responder');
});

Route::get('/webhooks/messenger', [MessengerWebhookController::class, 'verify'])
    ->name('webhooks.messenger.verify');

Route::post('/webhooks/messenger', [MessengerWebhookController::class, 'handle'])
    ->name('webhooks.messenger.handle');
