<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

Route::prefix('api')->group(function () {
    Route::get('/estado', [DashboardController::class, 'estado']);
    Route::post('/lote', [DashboardController::class, 'iniciarLote']);
    Route::post('/meta', [DashboardController::class, 'alterarMeta']);
    Route::post('/comando', [DashboardController::class, 'comando']);
});
