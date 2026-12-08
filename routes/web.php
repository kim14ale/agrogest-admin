<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check()
    ? redirect()->route(auth()->user()->homeRoute())
    : redirect()->route('login'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

/*
|--------------------------------------------------------------------------
| ADMINISTRACIÓN (solo administrador): catálogos que alimentan al Core
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'admin'])->prefix('admin')->group(function () {
    Route::get('/', Admin\DashboardController::class)->name('dashboard');

    Route::resource('breeds', Admin\BreedController::class)->except('show');
    Route::resource('stages', Admin\FeedingStageController::class)->except('show')
        ->parameters(['stages' => 'stage']);
    Route::resource('feeds', Admin\FeedController::class)->except('show');
    Route::resource('lots', Admin\LotController::class)->except('show');
    Route::resource('medicines', Admin\MedicineController::class)->except('show');
    Route::resource('animals', Admin\AnimalController::class)->except('show');
    Route::resource('users', Admin\UserController::class)->except('show');

    Route::get('parameters', [Admin\ParameterController::class, 'index'])->name('parameters.index');
    Route::put('parameters', [Admin\ParameterController::class, 'update'])->name('parameters.update');

    // Ventas (Core): solo el administrador registra ventas.
    Route::get('sales/preview', [Admin\SaleController::class, 'preview'])->name('sales.preview');
    Route::resource('sales', Admin\SaleController::class)->only(['index', 'create', 'store', 'destroy']);

    // Ejecutar ahora la tarea programada diaria del Core.
    Route::post('performance/run', [Admin\PerformanceController::class, 'run'])->name('performance.run');
});

/*
|--------------------------------------------------------------------------
| CORE: Motor de Rendimiento del Engorde
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->prefix('admin')->group(function () {
    // Dropdown dependiente Lote → Animales (responde JSON). Lo usan pesajes y tratamientos.
    Route::get('lots/{lot}/animals', [Admin\WeighingController::class, 'animalsByLot'])->name('lots.animals');
});

// Operario y administrador: pesajes y alimentación.
Route::middleware(['auth', 'role:admin,operator'])->prefix('admin')->group(function () {
    Route::resource('weighings', Admin\WeighingController::class)->except('show');
    Route::resource('feedings', Admin\FeedingController::class)->only(['index', 'create', 'store', 'destroy']);
});

// Veterinario y administrador: panel de rendimiento, ficha del animal y tratamientos.
Route::middleware(['auth', 'role:admin,vet'])->prefix('admin')->group(function () {
    Route::get('performance', [Admin\PerformanceController::class, 'index'])->name('performance.index');
    Route::get('review', [Admin\PerformanceController::class, 'review'])->name('performance.review');
    Route::get('animals/{animal}', [Admin\AnimalController::class, 'show'])->name('animals.show');
    Route::get('treatments/preview', [Admin\TreatmentController::class, 'preview'])->name('treatments.preview');
    Route::resource('treatments', Admin\TreatmentController::class)->only(['index', 'create', 'store', 'destroy']);
});
