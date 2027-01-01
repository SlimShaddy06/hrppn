<?php

declare(strict_types=1);

namespace App\Filament\Resources\OvertimeRequests;

use App\Enums\EmploymentStatus;
use App\Enums\OvertimeDayType;
use App\Enums\OvertimeStatus;
use App\Enums\SystemRole;
use App\Filament\Resources\OvertimeRequests\Pages\CreateOvertimeRequest;
use App\Filament\Resources\OvertimeRequests\Pages\ListOvertimeRequests;
use App\Models\Employment;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Services\Payroll\OvertimeCalculator;
use App\Support\BranchContext;
use App\Support\ClaimReceiptOptimizer;
use App\Support\MoneyHelper;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class OvertimeRequestResource extends Resource
{
    protected static ?string $model = OvertimeRequest::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?int $navigationSort = 21;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.overtime_request.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.overtime_request.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.payroll');
    }

    public static function canViewAny(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return parent::canViewAny()
            && $user !== null
            && ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value]));
    }

    /**
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['employment', 'employee', 'reviewer', 'payrollRun']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.resources.overtime_request.label'))
                    ->columns(2)
                    ->schema([
                        Select::make('employment_id')
                            ->label(__('hrppn.resources.overtime_request.fields.employee'))
                            ->relationship(
                                'employment',
                                'staff_no',
                                modifyQueryUsing: fn (Builder $query): Builder => $query
                                    ->with('employee')
                                    ->where('is_archived', false)
                                    ->where('status', EmploymentStatus::Active->value),
                            )
                            ->getOptionLabelFromRecordUsing(fn (Employment $record): string => "{$record->staff_no} — {$record->employee->full_name}")
                            ->required()
                            ->searchable()
                            ->preload()
                            ->live(),

                        DatePicker::make('work_date')
                            ->label(__('hrppn.resources.overtime_request.fields.work_date'))
                            ->required()
                            ->default(now()->toDateString())
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                if ($state === null || $state === '') {
                                    return;
                                }
                                $branch = app(BranchContext::class)->branch();
                                if ($branch === null) {
                                    return;
                                }
                                $detected = app(OvertimeCalculator::class)->detectDayType($branch, CarbonImmutable::parse($state));
                                $set('day_type', $detected->value);
                            }),

                        Select::make('day_type')
                            ->label(__('hrppn.resources.overtime_request.fields.day_type'))
                            ->options(OvertimeDayType::options())
                            ->default(OvertimeDayType::Normal->value)
                            ->required()
                            ->live(),

                        TextInput::make('hours')
                            ->label(__('hrppn.resources.overtime_request.fields.hours'))
                            ->numeric()
                            ->minValue(0.5)
                            ->maxValue(24)
                            ->step(0.5)
                            ->required()
                            ->live()
                            ->helperText(function (Get $get): string {
                                $empId = $get('employment_id');
                                $dayType = OvertimeDayType::tryFrom((string) $get('day_type'));
                                $hours = (float) ($get('hours') ?? 0);
                                if (! $empId || $dayType === null || $hours <= 0) {
                                    return '';
                                }
                                /** @var Employment|null $employment */
                                $employment = Employment::query()->find((int) $empId);
                                if ($employment === null) {
                                    return '';
                                }

                                $calc = app(OvertimeCalculator::class);
                                $estimate = $calc->calculate($employment, $dayType, $hours);
                                $eligibleText = $calc->isEligible($employment)
                                    ? ''
                                    : ' ('.__('hrppn.resources.overtime_request.messages.exceeds_salary_cap').')';

                                return __('hrppn.resources.overtime_request.fields.estimated_pay').': '.MoneyHelper::formatCents($estimate['amount_sen']).$eligibleText;
                            }),

                        Textarea::make('reason')
                            ->label(__('hrppn.resources.overtime_request.fields.reason'))
                            ->required()
                            ->rows(2)
                            ->columnSpanFull(),

                        self::attachmentUploadField(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('work_date', 'desc')
            ->groups([
                Group::make('work_date')
                    ->label('Bulan')
                    ->getKeyFromRecordUsing(fn (OvertimeRequest $record): string => $record->work_date->format('Y-m'))
                    ->getTitleFromRecordUsing(fn (OvertimeRequest $record): string => $record->work_date->locale(app()->getLocale())->translatedFormat('F Y'))
                    ->orderQueryUsing(fn (Builder $query, string $direction): Builder => $query->orderBy('work_date', $direction))
                    ->collapsible(),
            ])
            ->columns([
                TextColumn::make('employment.staff_no')
                    ->label(__('hrppn.resources.overtime_request.fields.staff_no'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('employee.full_name')
                    ->label(__('hrppn.resources.overtime_request.fields.employee'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (OvertimeRequest $record): ?string => $record->reason ? str($record->reason)->limit(45)->toString() : null),

                TextColumn::make('work_date')
                    ->label(__('hrppn.resources.overtime_request.fields.work_date'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y'))
                    ->sortable(),

                TextColumn::make('day_type')
                    ->label(__('hrppn.resources.overtime_request.fields.day_type'))
                    ->badge()
                    ->color(fn (OvertimeDayType $state): string => $state->getColor()),

                TextColumn::make('hours')
                    ->label(__('hrppn.resources.overtime_request.fields.hours'))
                    ->numeric(2)
                    ->summarize(Sum::make()->label('Jum. Jam')->numeric(2)),

                TextColumn::make('calculated_amount_sen')
                    ->label(__('hrppn.resources.overtime_request.fields.amount'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->badge()
                    ->color('primary')
                    ->summarize(
                        Sum::make()
                            ->label('Jum. RM')
                            ->formatStateUsing(fn ($state): string => MoneyHelper::formatCents((int) $state)),
                    ),

                TextColumn::make('status')
                    ->label(__('hrppn.resources.overtime_request.fields.status'))
                    ->badge()
                    ->color(fn (OvertimeStatus $state): string => $state->getColor())
                    ->description(function (OvertimeRequest $record): ?string {
                        if ($record->payrollRun !== null) {
                            return 'Gaji: '.$record->payrollRun->period_label;
                        }
                        if ($record->reviewer !== null) {
                            $when = $record->reviewed_at?->format('d/m/Y');

                            return $record->reviewer->name.($when ? " • {$when}" : '');
                        }

                        return null;
                    }),

                TextColumn::make('decision_notes')
                    ->label(__('hrppn.resources.overtime_request.fields.decision_notes'))
                    ->placeholder('-')
                    ->limit(40)
                    ->toggleable(isToggledHiddenByDefault: true),

                self::attachmentColumn(),
            ])
            ->filters([
                SelectFilter::make('period_month')
                    ->label('Bulan / Tahun')
                    ->options(function (): array {
                        $dates = OvertimeRequest::query()
                            ->orderByDesc('work_date')
                            ->pluck('work_date');

                        $options = [];
                        foreach ($dates as $date) {
                            if ($date === null) {
                                continue;
                            }
                            $key = $date->format('Y-m');
                            if (! isset($options[$key])) {
                                $options[$key] = $date->locale(app()->getLocale())->translatedFormat('F Y');
                            }
                        }

                        return $options;
                    })
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;
                        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}$/', $value)) {
                            return $query;
                        }
                        $start = CarbonImmutable::createFromFormat('Y-m', $value)->startOfMonth();
                        $end = $start->endOfMonth();

                        return $query->whereBetween('work_date', [$start->toDateString(), $end->toDateString()]);
                    }),

                SelectFilter::make('status')
                    ->label(__('hrppn.resources.overtime_request.fields.status'))
                    ->options(OvertimeStatus::options()),

                SelectFilter::make('employment_id')
                    ->label(__('hrppn.resources.overtime_request.fields.employee'))
                    ->relationship(
                        'employment',
                        'staff_no',
                        modifyQueryUsing: fn (Builder $query): Builder => $query->with('employee')->orderBy('staff_no'),
                    )
                    ->getOptionLabelFromRecordUsing(fn (Employment $record): string => "{$record->staff_no} — {$record->employee->full_name}")
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label(__('hrppn.resources.overtime_request.actions.approve'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (OvertimeRequest $record): bool => $record->status === OvertimeStatus::Pending && Gate::allows('approve', $record))
                    ->action(function (OvertimeRequest $record): void {
                        /** @var User $actor */
                        $actor = Auth::user();
                        $record->update([
                            'status' => OvertimeStatus::Approved,
                            'reviewed_by' => $actor->getKey(),
                            'reviewed_at' => now(),
                        ]);

                        Notification::make()
                            ->title(__('hrppn.resources.overtime_request.actions.approved_notice'))
                            ->success()
                            ->send();
                    }),

                Action::make('reject')
                    ->label(__('hrppn.resources.overtime_request.actions.reject'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (OvertimeRequest $record): bool => $record->status === OvertimeStatus::Pending && Gate::allows('approve', $record))
                    ->schema([
                        Textarea::make('decision_notes')
                            ->label(__('hrppn.resources.overtime_request.fields.decision_notes'))
                            ->required()
                            ->rows(2),
                    ])
                    ->action(function (OvertimeRequest $record, array $data): void {
                        /** @var User $actor */
                        $actor = Auth::user();
                        $record->update([
                            'status' => OvertimeStatus::Rejected,
                            'reviewed_by' => $actor->getKey(),
                            'reviewed_at' => now(),
                            'decision_notes' => (string) $data['decision_notes'],
                        ]);

                        Notification::make()
                            ->title(__('hrppn.resources.overtime_request.actions.rejected_notice'))
                            ->warning()
                            ->send();
                    }),

                DeleteAction::make()
                    ->visible(fn (OvertimeRequest $record): bool => $record->status === OvertimeStatus::Pending && $record->payroll_run_id === null && Gate::allows('delete', $record)),
            ]);
    }

    public static function attachmentUploadField(): FileUpload
    {
        return FileUpload::make('attachment_path')
            ->label(__('hrppn.resources.overtime_request.fields.attachment'))
            ->disk('private')
            ->directory('overtime-attachments')
            ->visibility('private')
            ->acceptedFileTypes(['application/pdf', 'image/*'])
            ->maxSize(51200)
            ->helperText(__('hrppn.resources.overtime_request.hints.attachment'))
            ->saveUploadedFileUsing(
                fn (TemporaryUploadedFile $file): ?string => ClaimReceiptOptimizer::storeUploadedFile(
                    file: $file,
                    disk: 'private',
                    directory: 'overtime-attachments',
                ),
            )
            ->columnSpanFull();
    }

    public static function attachmentColumn(): TextColumn
    {
        return TextColumn::make('attachment_path')
            ->label(__('hrppn.resources.overtime_request.fields.attachment'))
            ->badge()
            ->formatStateUsing(fn (?string $state): string => filled($state)
                ? __('hrppn.resources.overtime_request.actions.open_attachment')
                : '-')
            ->color(fn (?string $state): string => filled($state) ? 'primary' : 'gray')
            ->icon(fn (?string $state): ?string => filled($state) ? 'heroicon-o-paper-clip' : null)
            ->url(
                fn (OvertimeRequest $record): ?string => $record->attachmentSignedUrl(),
                shouldOpenInNewTab: true,
            )
            ->placeholder('-');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOvertimeRequests::route('/'),
            'create' => CreateOvertimeRequest::route('/create'),
        ];
    }
}
