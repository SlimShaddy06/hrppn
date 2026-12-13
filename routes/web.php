<?php

declare(strict_types=1);

use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin')->name('home');

Route::post('/locale/{locale}', [LocaleController::class, 'update'])
    ->middleware(['web'])
    ->name('locale.switch');
