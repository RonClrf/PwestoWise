<?php

use App\Http\Controllers\PwestoWiseController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PwestoWiseController::class, 'index'])->name('pwestowise.home');
Route::get('/locations/{province}/cities', [PwestoWiseController::class, 'cities'])
    ->where('province', '[0-9]{4,12}')->name('pwestowise.cities');
Route::post('/plan', [PwestoWiseController::class, 'plan'])->name('pwestowise.plan');
