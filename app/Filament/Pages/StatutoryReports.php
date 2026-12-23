<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\EmploymentStatus;
use App\Enums\PayrollStatus;
use App\Models\Branch;
use App\Models\Employment;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Payroll\PayslipPdfService;
use App\Services\Statutory\LhdnCp39Exporter;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class StatutoryReports extends Page
{
    protected string $view = 'filament.pages.statutory-reports';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static ?int $navigationSort = 25;

    protected static bool $shouldRegisterNavigation = false;

    public ?int $selectedRunId = null;

    public int $selectedYear = 2026;

    public ?int $selectedEmploymentId = null;

    public static function getNavigationLabel(): string
    {
        return __('hrppn.statutory_reports.nav_label');
    }

    public function getTitle(): string|Htmlable
    {
        return __('hrppn.statutory_reports.title');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.payroll');
    }

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user !== null && $user->can('ViewAny:PayrollRun');
    }

    public function mount(): void
    {
        $this->selectedYear = (int) now()->year;
        $this->selectedRunId = PayrollRun::query()
            ->whereIn('status', [PayrollStatus::Computed->value, PayrollStatus::Approved->value, PayrollStatus::Locked->value])
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->value('id');

        $this->selectedEmploymentId = Employment::query()
            ->where('is_archived', false)
            ->orderBy('staff_no')
            ->value('id');
    }

    public function downloadBorangE(): ?Response
    {
        /** @var Branch|null $branch */
        $branch = Filament::getTenant();
        if (! $branch instanceof Branch) {
            return null;
        }

        $bytes = app(PayslipPdfService::class)->renderBorangEPdf($branch, $this->selectedYear);
        $filename = "borang-e-{$branch->code}-{$this->selectedYear}.pdf";

        return response()->streamDownload(function () use ($bytes): void {
            echo $bytes;
        }, $filename, ['Content-Type' => 'application/pdf']);
    }

    public function downloadCp8d(): ?Response
    {
        /** @var Branch|null $branch */
        $branch = Filament::getTenant();
        if (! $branch instanceof Branch) {
            return null;
        }

        $csv = app(LhdnCp39Exporter::class)->exportCp8dCsv($branch, $this->selectedYear);
        $filename = "lhdn-cp8d-{$branch->code}-{$this->selectedYear}.csv";

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function downloadCp22(bool $cessation = false): ?Response
    {
        /** @var Branch|null $branch */
        $branch = Filament::getTenant();
        if (! $branch instanceof Branch) {
            return null;
        }

        $csv = app(LhdnCp39Exporter::class)->exportCp22Csv($branch, $this->selectedYear, $cessation);
        $prefix = $cessation ? 'lhdn-cp22a' : 'lhdn-cp22';
        $filename = "{$prefix}-{$branch->code}-{$this->selectedYear}.csv";

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $runs = PayrollRun::query()
            ->whereIn('status', [PayrollStatus::Computed->value, PayrollStatus::Approved->value, PayrollStatus::Locked->value])
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->get();

        $employments = Employment::query()
            ->with('employee')
            ->where('is_archived', false)
            ->whereIn('status', [EmploymentStatus::Active->value, EmploymentStatus::Terminated->value])
            ->orderBy('staff_no')
            ->get();

        $years = range((int) now()->year + 1, (int) now()->year - 3);

        return [
            'runs' => $runs,
            'employments' => $employments,
            'years' => $years,
            'selectedRun' => $this->selectedRunId ? $runs->firstWhere('id', $this->selectedRunId) : null,
        ];
    }
}
