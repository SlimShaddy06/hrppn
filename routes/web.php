<?php

declare(strict_types=1);

use App\Http\Controllers\EmployeeDocumentController;
use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin')->name('home');

Route::post('/locale/{locale}', [LocaleController::class, 'update'])
    ->middleware(['web'])
    ->name('locale.switch');

Route::get('/employee-documents/{document}/download', [EmployeeDocumentController::class, 'download'])
    ->middleware(['web', 'auth', 'signed'])
    ->name('employee-documents.download');
