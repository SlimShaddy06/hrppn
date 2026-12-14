<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Enums\PayrollLineType;
use App\Enums\PayrollStatus;
use App\Models\Branch;
use App\Models\Employment;
use App\Models\LeaveEntitlement;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Services\Statutory\BorangEaService;
use App\Support\MalaysianIcParser;
use App\Support\NumberToWordsHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class PayslipPdfService
{
    public function __construct(
        protected BorangEaService $borangEaService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function buildItemData(PayrollItem $item): array
    {
        $item->loadMissing([
            'branch',
            'payrollRun',
            'employee',
            'employment.department',
            'employment.position',
            'employment.grade',
            'lines',
        ]);

        $run = $item->payrollRun;
        $year = $run->year;
        $month = $run->month;

        $ytdItems = PayrollItem::query()
            ->withoutGlobalScope('branch')
            ->where('employee_id', $item->employee_id)
            ->whereHas('payrollRun', function ($query) use ($year, $month, $run): void {
                $query->where('year', $year)
                    ->where('month', '<=', $month)
                    ->where(function ($sub) use ($run): void {
                        $sub->whereIn('status', [PayrollStatus::Approved->value, PayrollStatus::Locked->value])
                            ->orWhereKey($run->getKey());
                    });
            })
            ->get();

        $annualLeaveBalance = LeaveEntitlement::query()
            ->withoutGlobalScope('branch')
            ->where('employment_id', $item->employment_id)
            ->where('year', $year)
            ->whereHas('leaveType', fn ($q) => $q->where('code', 'AL'))
            ->first()?->available_days;

        $logoDataUri = $this->resolveBranchLogoDataUri($item->branch);

        return [
            'item' => $item,
            'run' => $run,
            'branch' => $item->branch,
            'branchLogoDataUri' => $logoDataUri,
            'employee' => $item->employee,
            'employment' => $item->employment,
            'earnings' => $item->lines->where('type', PayrollLineType::Earning)->values(),
            'deductions' => $item->lines->where('type', PayrollLineType::Deduction)->values(),
            'employers' => $item->lines->where('type', PayrollLineType::Employer)->values(),
            'netInWordsMs' => NumberToWordsHelper::toMalayRinggit($item->net_salary_sen),
            'netInWordsEn' => NumberToWordsHelper::toEnglishRinggit($item->net_salary_sen),
            'annualLeaveBalance' => $annualLeaveBalance,
            'ytdGrossSen' => (int) $ytdItems->sum('gross_salary_sen'),
            'ytdEpfEmpSen' => (int) $ytdItems->sum('epf_employee_sen'),
            'ytdSocsoEmpSen' => (int) $ytdItems->sum('socso_employee_sen'),
            'ytdEisEmpSen' => (int) $ytdItems->sum('eis_employee_sen'),
            'ytdPcbSen' => (int) $ytdItems->sum('pcb_sen'),
            'ytdNetSen' => (int) $ytdItems->sum('net_salary_sen'),
        ];
    }

    public function renderSinglePdf(PayrollItem $item, string $paper = 'a4', ?string $password = null): string
    {
        $paperSize = in_array(strtolower($paper), ['a4', 'a5'], true) ? strtolower($paper) : 'a4';
        $data = $this->buildItemData($item);

        $pdf = Pdf::loadView('payroll.payslip-pdf', $data)->setPaper($paperSize, 'portrait');
        $dompdf = $pdf->getDomPDF();
        $dompdf->render();

        if ($password !== null && $password !== '') {
            $canvas = $dompdf->getCanvas();
            if (method_exists($canvas, 'get_cpdf')) {
                $canvas->get_cpdf()->setEncryption($password, $password, ['print']);
            }
        }

        return (string) $dompdf->output();
    }

    public function renderBulkMergedPdf(PayrollRun $run, string $paper = 'a4'): string
    {
        $paperSize = in_array(strtolower($paper), ['a4', 'a5'], true) ? strtolower($paper) : 'a4';

        /** @var list<PayrollItem> $items */
        $items = $run->items()->withoutGlobalScope('branch')->orderBy('staff_no')->get()->all();
        $sheets = array_map(fn (PayrollItem $item): array => $this->buildItemData($item), $items);

        $pdf = Pdf::loadView('payroll.payslips-bulk-pdf', [
            'run' => $run,
            'sheets' => $sheets,
        ])->setPaper($paperSize, 'portrait');

        return $pdf->output();
    }

    public function buildZipArchive(PayrollRun $run, string $paper = 'a4', bool $passwordProtect = false): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'hrppn_payslips_');
        if ($tempPath === false) {
            throw new RuntimeException('Unable to allocate temporary ZIP file.');
        }

        $zipPath = $tempPath.'.zip';
        @unlink($tempPath);

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create payslip ZIP archive.');
        }

        /** @var list<PayrollItem> $items */
        $items = $run->items()->withoutGlobalScope('branch')->with('employee')->orderBy('staff_no')->get()->all();

        foreach ($items as $item) {
            $password = $passwordProtect ? $this->resolvePassword($item) : null;
            $bytes = $this->renderSinglePdf($item, $paper, $password);
            $safeStaff = preg_replace('/[^A-Za-z0-9\-_]/', '_', $item->staff_no) ?: (string) $item->getKey();
            $zip->addFromString("payslip-{$safeStaff}-{$run->year}-".sprintf('%02d', $run->month).'.pdf', $bytes);
        }

        $zip->close();

        return $zipPath;
    }

    public function resolvePassword(PayrollItem $item): string
    {
        $item->loadMissing('employee');
        $ic = $item->employee->ic_no !== null
            ? MalaysianIcParser::normalize($item->employee->ic_no)
            : '';

        if (strlen($ic) >= 6) {
            return substr($ic, -6);
        }

        return $item->staff_no;
    }

    public function renderBorangEaPdf(Employment $employment, int $year): string
    {
        $data = $this->borangEaService->forEmployment($employment, $year);
        $data['branchLogoDataUri'] = $this->resolveBranchLogoDataUri($data['branch']);

        return Pdf::loadView('payroll.borang-ea-pdf', $data)->setPaper('a4', 'portrait')->output();
    }

    public function renderBorangEPdf(Branch $branch, int $year): string
    {
        $data = $this->borangEaService->borangESummary($branch, $year);
        $data['branchLogoDataUri'] = $this->resolveBranchLogoDataUri($branch);

        return Pdf::loadView('payroll.borang-e-pdf', $data)->setPaper('a4', 'portrait')->output();
    }

    public function renderSalaryConfirmationPdf(Employment $employment): string
    {
        $employment->loadMissing(['branch', 'employee', 'department', 'position', 'grade', 'employmentType']);

        return Pdf::loadView('payroll.salary-confirmation-pdf', [
            'employment' => $employment,
            'employee' => $employment->employee,
            'branch' => $employment->branch,
            'branchLogoDataUri' => $this->resolveBranchLogoDataUri($employment->branch),
            'salaryInWordsMs' => NumberToWordsHelper::toMalayRinggit($employment->current_basic_salary_sen),
            'salaryInWordsEn' => NumberToWordsHelper::toEnglishRinggit($employment->current_basic_salary_sen),
            'issuedAt' => now('Asia/Kuala_Lumpur'),
        ])->setPaper('a4', 'portrait')->output();
    }

    public function renderPaymentListPdf(PayrollRun $run): string
    {
        $run->loadMissing('branch');
        $items = $run->items()->withoutGlobalScope('branch')->with('employee')->orderBy('staff_no')->get();

        return Pdf::loadView('payroll.payment-list-pdf', [
            'run' => $run,
            'branch' => $run->branch,
            'branchLogoDataUri' => $this->resolveBranchLogoDataUri($run->branch),
            'items' => $items,
        ])->setPaper('a4', 'portrait')->output();
    }

    protected function resolveBranchLogoDataUri(?Branch $branch): ?string
    {
        if ($branch === null || ! filled($branch->logo_path)) {
            return null;
        }

        $disk = Storage::disk('public');
        if (! $disk->exists((string) $branch->logo_path)) {
            return null;
        }

        $raw = $disk->get((string) $branch->logo_path);
        $ext = strtolower(pathinfo((string) $branch->logo_path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'svg' => 'image/svg+xml',
            default => 'image/png',
        };

        return 'data:'.$mime.';base64,'.base64_encode($raw);
    }
}
