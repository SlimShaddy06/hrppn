<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exports\PaymentListExport;
use App\Models\Employment;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Payroll\PayslipPdfService;
use App\Services\Statutory\EpfCarumanExporter;
use App\Services\Statutory\LhdnCp39Exporter;
use App\Services\Statutory\PerkesoAssistExporter;
use App\Support\BranchContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PayslipPrintController extends Controller
{
    public function show(int $payrollItem, PayslipPdfService $pdfService): View
    {
        $item = $this->authorizeItem($payrollItem);

        return view('payroll.payslip-print', $pdfService->buildItemData($item));
    }

    public function pdf(int $payrollItem, Request $request, PayslipPdfService $pdfService): Response
    {
        $item = $this->authorizeItem($payrollItem);
        $paper = (string) $request->query('paper', 'a4');
        $bytes = $pdfService->renderSinglePdf($item, $paper);
        $filename = $this->payslipFilename($item);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function bulkPdf(int $payrollRun, Request $request, PayslipPdfService $pdfService): Response
    {
        $run = $this->authorizeRun($payrollRun);
        $paper = (string) $request->query('paper', 'a4');
        $bytes = $pdfService->renderBulkMergedPdf($run, $paper);
        $filename = "payslips-{$run->branch->code}-{$run->year}-".sprintf('%02d', $run->month).'.pdf';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function bulkZip(int $payrollRun, Request $request, PayslipPdfService $pdfService): BinaryFileResponse
    {
        $run = $this->authorizeRun($payrollRun);
        $paper = (string) $request->query('paper', 'a4');
        $protected = filter_var($request->query('protected', false), FILTER_VALIDATE_BOOLEAN);

        $zipPath = $pdfService->buildZipArchive($run, $paper, $protected);
        $filename = "payslips-{$run->branch->code}-{$run->year}-".sprintf('%02d', $run->month).'.zip';

        return response()->download($zipPath, $filename, [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    public function paymentListPdf(int $payrollRun, PayslipPdfService $pdfService): Response
    {
        $run = $this->authorizeRun($payrollRun);
        $bytes = $pdfService->renderPaymentListPdf($run);
        $filename = "payment-list-{$run->branch->code}-{$run->year}-".sprintf('%02d', $run->month).'.pdf';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function paymentListExcel(int $payrollRun): BinaryFileResponse
    {
        $run = $this->authorizeRun($payrollRun);
        $filename = "payment-list-{$run->branch->code}-{$run->year}-".sprintf('%02d', $run->month).'.xlsx';

        return Excel::download(new PaymentListExport($run), $filename);
    }

    public function epfCaruman(int $payrollRun, EpfCarumanExporter $exporter): Response
    {
        $run = $this->authorizeRun($payrollRun);
        $csv = $exporter->exportCsv($run);
        $filename = "kwsp-ecaruman-{$run->branch->code}-{$run->year}-".sprintf('%02d', $run->month).'.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function perkesoAssist(int $payrollRun, PerkesoAssistExporter $exporter): Response
    {
        $run = $this->authorizeRun($payrollRun);
        $txt = $exporter->exportAssistText($run);
        $filename = "perkeso-assist-{$run->branch->code}-{$run->year}-".sprintf('%02d', $run->month).'.txt';

        return response($txt, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function lhdnCp39(int $payrollRun, LhdnCp39Exporter $exporter): Response
    {
        $run = $this->authorizeRun($payrollRun);
        $txt = $exporter->exportCp39Text($run);
        $filename = "lhdn-cp39-{$run->branch->code}-{$run->year}-".sprintf('%02d', $run->month).'.txt';

        return response($txt, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function borangEa(int $employment, int $year, PayslipPdfService $pdfService): Response
    {
        $record = $this->authorizeEmploymentOrOwner($employment);
        $bytes = $pdfService->renderBorangEaPdf($record, $year);
        $safeStaff = preg_replace('/[^A-Za-z0-9\-_]/', '_', $record->staff_no) ?: (string) $record->getKey();
        $filename = "borang-ea-{$safeStaff}-{$year}.pdf";

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function salaryConfirmation(int $employment, PayslipPdfService $pdfService): Response
    {
        $record = $this->authorizeEmploymentOrOwner($employment);
        $bytes = $pdfService->renderSalaryConfirmationPdf($record);
        $safeStaff = preg_replace('/[^A-Za-z0-9\-_]/', '_', $record->staff_no) ?: (string) $record->getKey();
        $filename = "salary-confirmation-{$safeStaff}.pdf";

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    protected function authorizeItem(int $payrollItem): PayrollItem
    {
        app(BranchContext::class)->clear();

        /** @var PayrollItem $item */
        $item = PayrollItem::query()
            ->withoutGlobalScope('branch')
            ->with(['branch', 'payrollRun', 'employee'])
            ->findOrFail($payrollItem);

        app(PermissionRegistrar::class)->setPermissionsTeamId($item->branch_id);

        /** @var User|null $authUser */
        $authUser = Auth::user();
        if ($authUser !== null) {
            $authUser->unsetRelation('roles')->unsetRelation('permissions');
        }

        Gate::authorize('view', $item);

        return $item;
    }

    protected function authorizeRun(int $payrollRun): PayrollRun
    {
        app(BranchContext::class)->clear();

        /** @var PayrollRun $run */
        $run = PayrollRun::query()
            ->withoutGlobalScope('branch')
            ->with('branch')
            ->findOrFail($payrollRun);

        app(PermissionRegistrar::class)->setPermissionsTeamId($run->branch_id);

        /** @var User|null $authUser */
        $authUser = Auth::user();
        if ($authUser !== null) {
            $authUser->unsetRelation('roles')->unsetRelation('permissions');
        }

        Gate::authorize('view', $run);

        return $run;
    }

    protected function authorizeEmploymentOrOwner(int $employmentId): Employment
    {
        app(BranchContext::class)->clear();

        /** @var Employment $employment */
        $employment = Employment::query()
            ->withoutGlobalScope('branch')
            ->with(['branch', 'employee'])
            ->findOrFail($employmentId);

        app(PermissionRegistrar::class)->setPermissionsTeamId($employment->branch_id);

        /** @var User|null $authUser */
        $authUser = Auth::user();
        if ($authUser === null) {
            abort(403);
        }

        $authUser->unsetRelation('roles')->unsetRelation('permissions');

        if ($employment->employee->user_id !== $authUser->getKey()) {
            Gate::authorize('view', $employment);
        }

        return $employment;
    }

    protected function payslipFilename(PayrollItem $item): string
    {
        $safeStaff = preg_replace('/[^A-Za-z0-9\-_]/', '_', $item->staff_no) ?: (string) $item->getKey();

        return "payslip-{$safeStaff}-{$item->payrollRun->year}-".sprintf('%02d', $item->payrollRun->month).'.pdf';
    }
}
