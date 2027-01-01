<?php

declare(strict_types=1);

namespace App\Filament\Resources\OvertimeRequests\Pages;

use App\Enums\OvertimeStatus;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Models\OvertimeRequest;
use Carbon\CarbonImmutable;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

class ListOvertimeRequests extends ListRecords
{
    protected static string $resource = OvertimeRequestResource::class;

    public string $selectedPeriod = 'all';

    public function mount(): void
    {
        parent::mount();

        $latest = OvertimeRequest::query()
            ->orderByDesc('work_date')
            ->value('work_date');

        $this->selectedPeriod = $latest !== null
            ? CarbonImmutable::parse($latest)->format('Y-m')
            : CarbonImmutable::now('Asia/Kuala_Lumpur')->format('Y-m');
    }

    public function updatedSelectedPeriod(): void
    {
        $this->resetTable();
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                SchemaView::make('filament.resources.overtime-requests.monthly-summary'),
                $this->getTabsContentComponent(),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
                EmbeddedTable::make(),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    /**
     * @return array<string, string>
     */
    public function getAvailablePeriods(): array
    {
        $now = CarbonImmutable::now('Asia/Kuala_Lumpur');
        $keys = [
            $now->format('Y-m'),
            $now->subMonth()->format('Y-m'),
        ];

        $dates = OvertimeRequest::query()
            ->orderByDesc('work_date')
            ->pluck('work_date');

        foreach ($dates as $date) {
            if ($date !== null) {
                $keys[] = $date->format('Y-m');
            }
        }

        $keys = array_values(array_unique($keys));
        rsort($keys);

        $options = [];
        foreach ($keys as $key) {
            $options[$key] = CarbonImmutable::createFromFormat('Y-m', $key)
                ->locale(app()->getLocale())
                ->translatedFormat('F Y');
        }

        $options['all'] = __('hrppn.common.all').' Bulan';

        return $options;
    }

    /**
     * @return Builder<OvertimeRequest>|Relation|null
     */
    protected function getTableQuery(): Builder|Relation|null
    {
        $query = parent::getTableQuery();

        if ($query instanceof Builder && preg_match('/^\d{4}-\d{2}$/', $this->selectedPeriod)) {
            $start = CarbonImmutable::createFromFormat('Y-m', $this->selectedPeriod)->startOfMonth();
            $end = $start->endOfMonth();
            $query->whereBetween('work_date', [$start->toDateString(), $end->toDateString()]);
        }

        return $query;
    }

    /**
     * @return array{
     *     period_label: string,
     *     total_count: int,
     *     total_hours: float,
     *     total_sen: int,
     *     approved_count: int,
     *     approved_hours: float,
     *     approved_sen: int,
     *     pending_count: int,
     *     pending_hours: float,
     *     pending_sen: int,
     *     rejected_count: int,
     *     by_staff: list<array{
     *         staff_no: string,
     *         employee_name: string,
     *         total_count: int,
     *         approved_count: int,
     *         pending_count: int,
     *         rejected_count: int,
     *         approved_hours: float,
     *         total_hours: float,
     *         approved_sen: int,
     *         total_sen: int
     *     }>
     * }
     */
    public function getMonthlyOverview(): array
    {
        $query = OvertimeRequest::query()->with(['employment', 'employee']);
        $periods = $this->getAvailablePeriods();
        $periodLabel = $periods[$this->selectedPeriod] ?? $this->selectedPeriod;

        if (preg_match('/^\d{4}-\d{2}$/', $this->selectedPeriod)) {
            $start = CarbonImmutable::createFromFormat('Y-m', $this->selectedPeriod)->startOfMonth();
            $end = $start->endOfMonth();
            $query->whereBetween('work_date', [$start->toDateString(), $end->toDateString()]);
        }

        $records = $query->get();

        $approvedCount = 0;
        $approvedHours = 0.0;
        $approvedSen = 0;
        $pendingCount = 0;
        $pendingHours = 0.0;
        $pendingSen = 0;
        $rejectedCount = 0;
        $totalHours = 0.0;
        $totalSen = 0;
        $byStaffMap = [];

        /** @var OvertimeRequest $ot */
        foreach ($records as $ot) {
            $empId = (int) $ot->employment_id;
            $hours = (float) $ot->hours;
            $amountSen = (int) $ot->calculated_amount_sen;

            if (! isset($byStaffMap[$empId])) {
                $byStaffMap[$empId] = [
                    'staff_no' => $ot->employment?->staff_no ?? '-',
                    'employee_name' => $ot->employee?->full_name ?? '-',
                    'total_count' => 0,
                    'approved_count' => 0,
                    'pending_count' => 0,
                    'rejected_count' => 0,
                    'approved_hours' => 0.0,
                    'total_hours' => 0.0,
                    'approved_sen' => 0,
                    'total_sen' => 0,
                ];
            }

            $byStaffMap[$empId]['total_count']++;

            if ($ot->status !== OvertimeStatus::Cancelled && $ot->status !== OvertimeStatus::Rejected) {
                $totalHours += $hours;
                $totalSen += $amountSen;
                $byStaffMap[$empId]['total_hours'] += $hours;
                $byStaffMap[$empId]['total_sen'] += $amountSen;
            }

            if ($ot->status === OvertimeStatus::Approved) {
                $approvedCount++;
                $approvedHours += $hours;
                $approvedSen += $amountSen;
                $byStaffMap[$empId]['approved_count']++;
                $byStaffMap[$empId]['approved_hours'] += $hours;
                $byStaffMap[$empId]['approved_sen'] += $amountSen;
            } elseif ($ot->status === OvertimeStatus::Pending) {
                $pendingCount++;
                $pendingHours += $hours;
                $pendingSen += $amountSen;
                $byStaffMap[$empId]['pending_count']++;
            } elseif ($ot->status === OvertimeStatus::Rejected) {
                $rejectedCount++;
                $byStaffMap[$empId]['rejected_count']++;
            }
        }

        $byStaff = array_values($byStaffMap);
        usort($byStaff, fn (array $a, array $b): int => strcmp($a['staff_no'], $b['staff_no']));

        return [
            'period_label' => $periodLabel,
            'total_count' => $records->count(),
            'total_hours' => round($totalHours, 2),
            'total_sen' => $totalSen,
            'approved_count' => $approvedCount,
            'approved_hours' => round($approvedHours, 2),
            'approved_sen' => $approvedSen,
            'pending_count' => $pendingCount,
            'pending_hours' => round($pendingHours, 2),
            'pending_sen' => $pendingSen,
            'rejected_count' => $rejectedCount,
            'by_staff' => $byStaff,
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $query = OvertimeRequest::query();
        if (preg_match('/^\d{4}-\d{2}$/', $this->selectedPeriod)) {
            $start = CarbonImmutable::createFromFormat('Y-m', $this->selectedPeriod)->startOfMonth();
            $end = $start->endOfMonth();
            $query->whereBetween('work_date', [$start->toDateString(), $end->toDateString()]);
        }

        $counts = $query
            ->toBase()
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status')
            ->map(fn ($c): int => (int) $c)
            ->all();

        $total = array_sum($counts);

        return [
            'all' => Tab::make('Semua')
                ->badge($total),

            'pending' => Tab::make(OvertimeStatus::Pending->getLabel())
                ->badge($counts[OvertimeStatus::Pending->value] ?? 0)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', OvertimeStatus::Pending->value)),

            'approved' => Tab::make(OvertimeStatus::Approved->getLabel())
                ->badge($counts[OvertimeStatus::Approved->value] ?? 0)
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', OvertimeStatus::Approved->value)),

            'rejected' => Tab::make(OvertimeStatus::Rejected->getLabel())
                ->badge($counts[OvertimeStatus::Rejected->value] ?? 0)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', OvertimeStatus::Rejected->value)),

            'cancelled' => Tab::make(OvertimeStatus::Cancelled->getLabel())
                ->badge($counts[OvertimeStatus::Cancelled->value] ?? 0)
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', OvertimeStatus::Cancelled->value)),
        ];
    }
}
