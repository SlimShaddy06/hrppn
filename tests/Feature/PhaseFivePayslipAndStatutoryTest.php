<?php

declare(strict_types=1);

use App\Enums\EmploymentStatus;
use App\Enums\PayrollStatus;
use App\Jobs\SendPayslipEmailJob;
use App\Mail\PayslipMail;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Payroll\PayslipPdfService;
use App\Services\Statutory\BorangEaService;
use App\Services\Statutory\EpfCarumanExporter;
use App\Services\Statutory\LhdnCp39Exporter;
use App\Services\Statutory\PerkesoAssistExporter;
use App\Support\BranchContext;
use App\Support\NumberToWordsHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
});

it('converts net salary cents into Malay and English words', function (): void {
    expect(NumberToWordsHelper::toMalayRinggit(325050))
        ->toBe('Ringgit Malaysia Tiga Ribu Dua Ratus Lima Puluh Dan Lima Puluh Sen Sahaja');
    expect(NumberToWordsHelper::toEnglishRinggit(325050))
        ->toBe('Ringgit Malaysia Three Thousand Two Hundred Fifty And Fifty Sen Only');
});

it('generates single PDF (A4/A5), bulk merged PDF, protected ZIP, and queued payslip emails', function (): void {
    Mail::fake();

    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    /** @var PayrollRun $run */
    $run = PayrollRun::query()
        ->where('branch_id', $besut->getKey())
        ->whereIn('status', [PayrollStatus::Approved->value, PayrollStatus::Locked->value])
        ->firstOrFail();

    /** @var PayrollItem $item */
    $item = $run->items()->with('employee')->firstOrFail();
    $item->employee->update(['personal_email' => 'staf.payslip@ppn.test']);

    $pdfService = app(PayslipPdfService::class);
    $a4Bytes = $pdfService->renderSinglePdf($item, 'a4');
    $a5Bytes = $pdfService->renderSinglePdf($item, 'a5');
    expect(substr($a4Bytes, 0, 4))->toBe('%PDF');
    expect(substr($a5Bytes, 0, 4))->toBe('%PDF');

    $bulkBytes = $pdfService->renderBulkMergedPdf($run, 'a4');
    expect(substr($bulkBytes, 0, 4))->toBe('%PDF');

    $zipPath = $pdfService->buildZipArchive($run, 'a4', true);
    $zip = new ZipArchive;
    expect($zip->open($zipPath))->toBeTrue();
    expect($zip->numFiles)->toBe($run->items()->count());
    $zip->close();
    @unlink($zipPath);

    // Queued job sends encrypted PDF attachment
    SendPayslipEmailJob::dispatchSync($item->getKey());
    Mail::assertSent(PayslipMail::class, function (PayslipMail $mail): bool {
        return $mail->hasTo('staf.payslip@ppn.test') && substr($mail->pdfBytes, 0, 4) === '%PDF';
    });

    // HTTP endpoints for HR admin
    $this->actingAs($besutAdmin)->get(route('payroll.payslip.pdf', ['payrollItem' => $item, 'paper' => 'a4']))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    $this->actingAs($besutAdmin)->get(route('payroll.run.payslips-pdf', ['payrollRun' => $run]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    $this->actingAs($besutAdmin)->get(route('payroll.run.payslips-zip', ['payrollRun' => $run]))
        ->assertOk();
});

it('exports EPF e-Caruman, PERKESO ASSIST, LHDN CP39/CP8D/CP22, Borang EA/E, Salary Confirmation, and Payment List', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    /** @var PayrollRun $run */
    $run = PayrollRun::query()
        ->where('branch_id', $besut->getKey())
        ->whereIn('status', [PayrollStatus::Approved->value, PayrollStatus::Locked->value])
        ->firstOrFail();

    /** @var PayrollItem $item */
    $item = $run->items()->with('employment')->firstOrFail();

    // Statutory file exports
    $epfCsv = app(EpfCarumanExporter::class)->exportCsv($run);
    expect($epfCsv)->toContain('EPF_EMPLOYER_NO')->toContain($item->staff_no);

    $socsoTxt = app(PerkesoAssistExporter::class)->exportAssistText($run);
    expect($socsoTxt)->toContain('EMPLOYER_CODE')->toContain(strtoupper($item->employee_name));

    $lhdnExporter = app(LhdnCp39Exporter::class);
    $cp39Txt = $lhdnExporter->exportCp39Text($run);
    expect($cp39Txt)->toContain('EMPLOYER_E_NO');

    $cp8dCsv = $lhdnExporter->exportCp8dCsv($besut, $run->year);
    expect($cp8dCsv)->toContain('GROSS_REMUNERATION_RM')->toContain(strtoupper($item->employee_name));

    // Terminated employee appears in CP22A
    $leaver = Employee::query()->create(['full_name' => 'Hassan Bersara', 'ic_no' => '660505-11-5111']);
    Employment::query()->create([
        'employee_id' => $leaver->getKey(),
        'staff_no' => 'PPKBESUT-LEAVER-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2015-01-01',
        'terminated_at' => now()->toDateString(),
        'current_basic_salary_sen' => 300000,
        'status' => EmploymentStatus::Terminated,
    ]);
    $cp22aCsv = $lhdnExporter->exportCp22Csv($besut, (int) now()->year, true);
    expect($cp22aCsv)->toContain('CP22A')->toContain('PPKBESUT-LEAVER-01');

    // Borang EA & E
    $eaData = app(BorangEaService::class)->forEmployment($item->employment, $run->year);
    expect($eaData['gross_sen'])->toBeGreaterThanOrEqual($item->gross_salary_sen);

    $eSummary = app(BorangEaService::class)->borangESummary($besut, $run->year);
    expect($eSummary['employee_count'])->toBeGreaterThan(0);

    // HTTP endpoints
    $this->actingAs($besutAdmin)->get("/admin/{$besut->code}/statutory-reports")->assertOk();
    $this->actingAs($besutAdmin)->get(route('payroll.run.epf-ecaruman', $run))->assertOk();
    $this->actingAs($besutAdmin)->get(route('payroll.run.perkeso-assist', $run))->assertOk();
    $this->actingAs($besutAdmin)->get(route('payroll.run.lhdn-cp39', $run))->assertOk();
    $this->actingAs($besutAdmin)->get(route('payroll.run.payment-list-pdf', $run))->assertOk();
    $this->actingAs($besutAdmin)->get(route('payroll.run.payment-list-excel', $run))->assertOk();
    $this->actingAs($besutAdmin)->get(route('payroll.employment.borang-ea', ['employment' => $item->employment_id, 'year' => $run->year]))->assertOk();
    $this->actingAs($besutAdmin)->get(route('payroll.employment.salary-confirmation', ['employment' => $item->employment_id]))->assertOk();
});

it('enforces branch isolation and staff-only restrictions on Phase 5 PDF and statutory endpoints', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $kemamanAdmin */
    $kemamanAdmin = User::query()->where('email', 'admin.kmn@ppn.test')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    /** @var PayrollRun $besutRun */
    $besutRun = PayrollRun::query()->where('branch_id', $besut->getKey())->firstOrFail();
    /** @var Employee $ownEmployee */
    $ownEmployee = Employee::query()->where('user_id', $staffUser->getKey())->firstOrFail();
    /** @var PayrollItem $ownItem */
    $ownItem = $besutRun->items()->where('employee_id', $ownEmployee->getKey())->firstOrFail();
    /** @var PayrollItem $otherItem */
    $otherItem = $besutRun->items()->where('employee_id', '!=', $ownEmployee->getKey())->firstOrFail();

    // Staff CAN download own PDF, Borang EA, and Salary Confirmation
    $this->actingAs($staffUser)->get(route('payroll.payslip.pdf', $ownItem))->assertOk();
    $this->actingAs($staffUser)->get(route('payroll.employment.borang-ea', ['employment' => $ownItem->employment_id, 'year' => $besutRun->year]))->assertOk();
    $this->actingAs($staffUser)->get(route('payroll.employment.salary-confirmation', ['employment' => $ownItem->employment_id]))->assertOk();

    // Staff CANNOT access colleague docs, admin statutory page, or bulk exports
    $this->actingAs($staffUser)->get(route('payroll.payslip.pdf', $otherItem))->assertForbidden();
    $this->actingAs($staffUser)->get(route('payroll.employment.borang-ea', ['employment' => $otherItem->employment_id, 'year' => $besutRun->year]))->assertForbidden();
    $this->actingAs($staffUser)->get("/admin/{$besut->code}/statutory-reports")->assertForbidden();
    $this->actingAs($staffUser)->get(route('payroll.run.epf-ecaruman', $besutRun))->assertForbidden();

    // Kemaman admin CANNOT download Besut statutory exports or bulk payslips
    $this->actingAs($kemamanAdmin)->get("/admin/{$besut->code}/statutory-reports")->assertNotFound();
    $this->actingAs($kemamanAdmin)->get(route('payroll.run.epf-ecaruman', $besutRun))->assertForbidden();
    $this->actingAs($kemamanAdmin)->get(route('payroll.run.payslips-pdf', $besutRun))->assertForbidden();
});
