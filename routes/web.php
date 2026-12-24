<?php

declare(strict_types=1);

use App\Http\Controllers\AccountViewModeController;
use App\Http\Controllers\ClaimReceiptController;
use App\Http\Controllers\EmployeeDocumentController;
use App\Http\Controllers\EmployeePhotoController;
use App\Http\Controllers\LeaveDocumentController;
use App\Http\Controllers\LetterDownloadController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\OvertimeAttachmentController;
use App\Http\Controllers\PayslipPrintController;
use App\Http\Controllers\StaffAttachmentController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin')->name('home');

Route::post('/locale/{locale}', [LocaleController::class, 'update'])
    ->middleware(['web'])
    ->name('locale.switch');

Route::post('/view-mode/{mode}', [AccountViewModeController::class, 'update'])
    ->middleware(['web', 'auth'])
    ->name('view-mode.switch');

Route::get('/employee-documents/{document}/download', [EmployeeDocumentController::class, 'download'])
    ->middleware(['web', 'auth', 'signed'])
    ->name('employee-documents.download');

Route::get('/employee-trainings/{training}/download', [StaffAttachmentController::class, 'downloadTrainingCertificate'])
    ->middleware(['web', 'auth', 'signed'])
    ->name('employee-trainings.download');

Route::get('/employee-disciplinary/{record}/download', [StaffAttachmentController::class, 'downloadDisciplinaryAttachment'])
    ->middleware(['web', 'auth', 'signed'])
    ->name('employee-disciplinary.download');

Route::get('/payroll/payslip/{payrollItem}/print', [PayslipPrintController::class, 'show'])
    ->middleware(['web', 'auth'])
    ->name('payroll.payslip.print');

Route::get('/payroll/payslip/{payrollItem}/pdf', [PayslipPrintController::class, 'pdf'])
    ->middleware(['web', 'auth'])
    ->name('payroll.payslip.pdf');

Route::get('/payroll/run/{payrollRun}/payslips-pdf', [PayslipPrintController::class, 'bulkPdf'])
    ->middleware(['web', 'auth'])
    ->name('payroll.run.payslips-pdf');

Route::get('/payroll/run/{payrollRun}/payslips-zip', [PayslipPrintController::class, 'bulkZip'])
    ->middleware(['web', 'auth'])
    ->name('payroll.run.payslips-zip');

Route::get('/payroll/run/{payrollRun}/payment-list-pdf', [PayslipPrintController::class, 'paymentListPdf'])
    ->middleware(['web', 'auth'])
    ->name('payroll.run.payment-list-pdf');

Route::get('/payroll/run/{payrollRun}/payment-list-excel', [PayslipPrintController::class, 'paymentListExcel'])
    ->middleware(['web', 'auth'])
    ->name('payroll.run.payment-list-excel');

Route::get('/payroll/run/{payrollRun}/epf-ecaruman', [PayslipPrintController::class, 'epfCaruman'])
    ->middleware(['web', 'auth'])
    ->name('payroll.run.epf-ecaruman');

Route::get('/payroll/run/{payrollRun}/perkeso-assist', [PayslipPrintController::class, 'perkesoAssist'])
    ->middleware(['web', 'auth'])
    ->name('payroll.run.perkeso-assist');

Route::get('/payroll/run/{payrollRun}/lhdn-cp39', [PayslipPrintController::class, 'lhdnCp39'])
    ->middleware(['web', 'auth'])
    ->name('payroll.run.lhdn-cp39');

Route::get('/payroll/employment/{employment}/borang-ea/{year}', [PayslipPrintController::class, 'borangEa'])
    ->middleware(['web', 'auth'])
    ->name('payroll.employment.borang-ea');

Route::get('/payroll/employment/{employment}/salary-confirmation', [PayslipPrintController::class, 'salaryConfirmation'])
    ->middleware(['web', 'auth'])
    ->name('payroll.employment.salary-confirmation');

Route::get('/leave-applications/{application}/document', [LeaveDocumentController::class, 'download'])
    ->middleware(['web', 'auth', 'signed'])
    ->name('leave-applications.document');

Route::get('/claim-items/{claimItem}/receipt', [ClaimReceiptController::class, 'download'])
    ->middleware(['web', 'auth', 'signed'])
    ->name('claims.receipt');

Route::get('/overtime-requests/{overtimeRequest}/attachment', [OvertimeAttachmentController::class, 'download'])
    ->middleware(['web', 'auth', 'signed'])
    ->name('overtime-requests.attachment');

Route::get('/letters/{letter}/download', [LetterDownloadController::class, 'download'])
    ->middleware(['web', 'auth', 'signed'])
    ->name('letters.download');

Route::get('/storage/employee-photos/{filename}', [EmployeePhotoController::class, 'show'])
    ->where('filename', '[A-Za-z0-9._-]+')
    ->middleware(['web', 'auth'])
    ->name('employee-photos.fallback');
