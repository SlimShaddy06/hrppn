<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\Pages;

use App\Actions\Employee\BulkAnnualIncrementAction;
use App\Enums\CalculationType;
use App\Enums\EmploymentStatus;
use App\Exports\EmployeeTemplateExport;
use App\Filament\Resources\Employments\Actions\AddStaffModalAction;
use App\Filament\Resources\Employments\EmploymentResource;
use App\Imports\EmployeesImport;
use App\Models\Branch;
use App\Models\Employment;
use App\Support\HrppnCache;
use App\Support\MoneyHelper;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ListEmployments extends ListRecords
{
    protected static string $resource = EmploymentResource::class;

    /**
     * @return Builder<Model>|null
     */
    protected function getTableQuery(): ?Builder
    {
        return parent::getTableQuery()?->with([
            'branch:id,code,name,type',
            'department:id,name_ms,name_en',
            'position:id,name_ms,name_en',
            'employmentType:id,name_ms,name_en',
            'employee:id,user_id,full_name,ic_no,photo_path',
        ]);
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        if (! EmploymentResource::isHqStateWideView()) {
            return [];
        }

        $cacheKey = sprintf('hrppn:employments_tabs:v%d', HrppnCache::referenceVersion());

        /** @var array{branches: list<array{id: int, code: string}>, counts: array<int, int>} $cached */
        $cached = Cache::remember($cacheKey, HrppnCache::REFERENCE_TTL_SECONDS, static function (): array {
            $branches = Branch::query()
                ->select(['id', 'code', 'type'])
                ->where('is_active', true)
                ->orderByRaw("CASE WHEN type = 'PPN' THEN 0 ELSE 1 END")
                ->orderBy('code')
                ->get()
                ->map(static fn (Branch $branch): array => [
                    'id' => (int) $branch->getKey(),
                    'code' => $branch->code,
                ])
                ->all();

            $counts = Employment::query()
                ->withoutGlobalScope('branch')
                ->where('is_archived', false)
                ->selectRaw('branch_id, count(*) as aggregate')
                ->groupBy('branch_id')
                ->pluck('aggregate', 'branch_id')
                ->map(static fn (mixed $v): int => (int) $v)
                ->all();

            return [
                'branches' => $branches,
                'counts' => $counts,
            ];
        });

        $tabs = [];
        $totalCount = 0;

        foreach ($cached['branches'] as $branch) {
            $branchId = $branch['id'];
            $count = (int) ($cached['counts'][$branchId] ?? 0);
            $totalCount += $count;

            $tabs[$branch['code']] = Tab::make($branch['code'])
                ->badge($count)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('branch_id', $branchId));
        }

        $tabs['all'] = Tab::make(__('hrppn.common.all'))
            ->badge($totalCount);

        return $tabs;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadTemplate')
                ->label(__('hrppn.resources.employment.actions.download_template'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->visible(fn (): bool => EmploymentResource::canCreate())
                ->action(fn (): BinaryFileResponse => Excel::download(new EmployeeTemplateExport, 'hrppn-staff-template.xlsx')),

            Action::make('importExcel')
                ->label(__('hrppn.resources.employment.actions.import_excel'))
                ->icon('heroicon-o-arrow-up-tray')
                ->color('warning')
                ->visible(fn (): bool => EmploymentResource::canCreate())
                ->form([
                    FileUpload::make('file')
                        ->label(__('hrppn.resources.employment.actions.import_file'))
                        ->disk('private')
                        ->directory('imports')
                        ->acceptedFileTypes([
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'text/csv',
                            'application/vnd.ms-excel',
                        ])
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $tenant = Filament::getTenant();
                    if (! $tenant instanceof Branch) {
                        return;
                    }

                    $path = Storage::disk('private')->path((string) $data['file']);
                    $import = new EmployeesImport($tenant);
                    Excel::import($import, $path);
                    Storage::disk('private')->delete((string) $data['file']);

                    Notification::make()
                        ->title(__('hrppn.import.success_title'))
                        ->body(__('hrppn.import.success_body', [
                            'imported' => $import->importedCount,
                            'failed' => count($import->rowErrors),
                        ]))
                        ->status(count($import->rowErrors) > 0 ? 'warning' : 'success')
                        ->send();
                }),

            Action::make('bulkAnnualIncrement')
                ->label(__('hrppn.resources.employment.actions.bulk_increment'))
                ->icon('heroicon-o-arrow-trending-up')
                ->color('success')
                ->visible(fn (): bool => EmploymentResource::canCreate())
                ->schema([
                    Select::make('mode')
                        ->label(__('hrppn.resources.employment.actions.increment_mode'))
                        ->options(CalculationType::options())
                        ->default(CalculationType::PercentOfBasic->value)
                        ->required(),
                    TextInput::make('amount')
                        ->label(__('hrppn.resources.employment.actions.increment_value'))
                        ->numeric()
                        ->minValue(0.01)
                        ->required()
                        ->helperText(__('hrppn.resources.employment.actions.increment_value_hint')),
                    DatePicker::make('effective_date')
                        ->label(__('hrppn.relations.salary_histories.effective_date'))
                        ->default(now()->startOfMonth()->toDateString())
                        ->required(),
                    Select::make('department_id')
                        ->label(__('hrppn.resources.employment.fields.department'))
                        ->relationship('department', 'name_ms')
                        ->placeholder(__('hrppn.common.all')),
                    Textarea::make('notes')
                        ->label(__('hrppn.relations.salary_histories.notes'))
                        ->rows(2),
                ])
                ->action(function (array $data): void {
                    $mode = CalculationType::from((string) $data['mode']);
                    $raw = (float) $data['amount'];
                    $value = $mode === CalculationType::PercentOfBasic
                        ? (int) round($raw * 100)
                        : MoneyHelper::toCents($raw);

                    $query = Employment::query()
                        ->where('is_archived', false)
                        ->where('status', EmploymentStatus::Active->value);

                    if (! empty($data['department_id'])) {
                        $query->where('department_id', (int) $data['department_id']);
                    }

                    $count = app(BulkAnnualIncrementAction::class)->execute(
                        employments: $query->get(),
                        mode: $mode,
                        value: $value,
                        effectiveDate: CarbonImmutable::parse((string) $data['effective_date']),
                        notes: isset($data['notes']) ? (string) $data['notes'] : null,
                    );

                    Notification::make()
                        ->title(__('hrppn.resources.employment.actions.bulk_increment_notice', ['count' => $count]))
                        ->success()
                        ->send();
                }),

            AddStaffModalAction::make(),
        ];
    }
}
