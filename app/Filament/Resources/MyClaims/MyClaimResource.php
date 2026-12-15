<?php

declare(strict_types=1);

namespace App\Filament\Resources\MyClaims;

use App\Enums\ClaimStatus;
use App\Enums\SystemRole;
use App\Filament\Resources\Claims\Support\ClaimItemsModalAction;
use App\Filament\Resources\MyClaims\Pages\CreateMyClaim;
use App\Filament\Resources\MyClaims\Pages\ListMyClaims;
use App\Models\Claim;
use App\Models\ClaimType;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\User;
use App\Services\Claim\ClaimService;
use App\Support\ClaimReceiptOptimizer;
use App\Support\MoneyHelper;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class MyClaimResource extends Resource
{
    protected static ?string $model = Claim::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-receipt-refund';

    protected static ?int $navigationSort = 2;

    protected static bool $shouldRegisterNavigation = false;

    public static function getNavigationLabel(): string
    {
        return __('hrppn.nav.apply.claim');
    }

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.my_claim.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.my_claim.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.apply');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canShowInApplyMenu(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null || ! static::canViewAny()) {
            return false;
        }

        if (! ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value]))) {
            return true;
        }

        return Employee::query()
            ->withoutGlobalScope('branch')
            ->where('user_id', $user->getKey())
            ->exists();
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    /**
     * @return Builder<Claim>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = Auth::user();
        $userId = $user?->getKey() ?? 0;

        return Claim::query()
            ->withoutGlobalScope('branch')
            ->with('items.claimType')
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $userId));
    }

    public static function resolveActiveEmployment(): ?Employment
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return null;
        }

        return Employment::query()
            ->withoutGlobalScope('branch')
            ->with(['branch', 'employee'])
            ->where('is_archived', false)
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $user->getKey()))
            ->first();
    }

    public static function form(Schema $schema): Schema
    {
        $employment = static::resolveActiveEmployment();
        $branchId = $employment->branch_id ?? 0;

        $activeClaimTypes = ClaimType::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->get();

        $claimTypes = $activeClaimTypes
            ->mapWithKeys(fn (ClaimType $t): array => [$t->getKey() => $t->localized_name])
            ->all();

        $mileageTypeIds = $activeClaimTypes
            ->where('is_mileage', true)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $receiptRequiredTypeIds = $activeClaimTypes
            ->where('requires_receipt', true)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        return $schema
            ->components([
                Section::make(__('hrppn.resources.my_claim.label'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')
                            ->label(__('hrppn.resources.claim.fields.title'))
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),

                        TextInput::make('claim_month')
                            ->label(__('hrppn.resources.payroll_run.fields.month'))
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(12)
                            ->default((int) now()->month)
                            ->required(),

                        TextInput::make('claim_year')
                            ->label(__('hrppn.resources.payroll_run.fields.year'))
                            ->numeric()
                            ->minValue(2020)
                            ->maxValue(2050)
                            ->default((int) now()->year)
                            ->required(),

                        Toggle::make('pay_with_payroll')
                            ->label(__('hrppn.resources.claim.fields.pay_with_payroll'))
                            ->default(true)
                            ->columnSpanFull(),

                        Repeater::make('items')
                            ->label(__('hrppn.resources.claim.fields.items'))
                            ->columns(2)
                            ->minItems(1)
                            ->schema([
                                Select::make('claim_type_id')
                                    ->label(__('hrppn.resources.claim_type.label'))
                                    ->options($claimTypes)
                                    ->required()
                                    ->live(),

                                DatePicker::make('expense_date')
                                    ->label(__('hrppn.resources.claim.fields.expense_date'))
                                    ->default(now()->toDateString())
                                    ->required(),

                                TextInput::make('description')
                                    ->label(__('hrppn.resources.claim.fields.description'))
                                    ->required()
                                    ->maxLength(255)
                                    ->columnSpanFull(),

                                TextInput::make('distance_km')
                                    ->label(__('hrppn.resources.claim.fields.distance_km'))
                                    ->numeric()
                                    ->minValue(0.1)
                                    ->visible(function (Get $get) use ($mileageTypeIds): bool {
                                        $typeId = (int) ($get('claim_type_id') ?? 0);

                                        return $typeId > 0 && in_array($typeId, $mileageTypeIds, true);
                                    }),

                                TextInput::make('amount_rm')
                                    ->label(__('hrppn.resources.claim.fields.amount_rm'))
                                    ->numeric()
                                    ->minValue(0.01)
                                    ->prefix('RM')
                                    ->visible(function (Get $get) use ($mileageTypeIds): bool {
                                        $typeId = (int) ($get('claim_type_id') ?? 0);

                                        return $typeId <= 0 || ! in_array($typeId, $mileageTypeIds, true);
                                    }),

                                FileUpload::make('receipt_path')
                                    ->label(__('hrppn.resources.claim.fields.receipt'))
                                    ->disk('private')
                                    ->directory('claim-receipts')
                                    ->visibility('private')
                                    ->acceptedFileTypes(['application/pdf', 'image/*'])
                                    ->maxSize(51200)
                                    ->required(function (Get $get) use ($receiptRequiredTypeIds): bool {
                                        $typeId = (int) ($get('claim_type_id') ?? 0);

                                        return in_array($typeId, $receiptRequiredTypeIds, true);
                                    })
                                    ->helperText(function (Get $get) use ($receiptRequiredTypeIds): string {
                                        $typeId = (int) ($get('claim_type_id') ?? 0);

                                        if ($typeId > 0 && in_array($typeId, $receiptRequiredTypeIds, true)) {
                                            return __('hrppn.resources.claim.hints.receipt_required');
                                        }

                                        return __('hrppn.resources.claim.hints.receipt_optional');
                                    })
                                    ->saveUploadedFileUsing(
                                        fn (TemporaryUploadedFile $file): ?string => ClaimReceiptOptimizer::storeUploadedFile($file),
                                    )
                                    ->columnSpanFull(),
                            ])
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->recordAction('view_items')
            ->columns([
                TextColumn::make('claim_no')->label(__('hrppn.resources.claim.fields.claim_no'))->searchable(),
                TextColumn::make('title')->label(__('hrppn.resources.claim.fields.title'))->searchable(),
                TextColumn::make('total_amount_sen')
                    ->label(__('hrppn.resources.claim.fields.total_amount'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->badge()
                    ->color('primary'),
                ClaimItemsModalAction::receiptCountColumn(),
                TextColumn::make('status')
                    ->label(__('hrppn.resources.claim.fields.status'))
                    ->badge()
                    ->color(fn (ClaimStatus $state): string => $state->getColor()),
                TextColumn::make('decision_notes')
                    ->label(__('hrppn.resources.profile_update_request.fields.decision_notes'))
                    ->placeholder('-'),
            ])
            ->recordActions([
                ClaimItemsModalAction::make(),
                Action::make('cancel')
                    ->label(__('hrppn.resources.leave_application.actions.cancel'))
                    ->icon('heroicon-o-no-symbol')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->visible(fn (Claim $record): bool => $record->status === ClaimStatus::Pending)
                    ->action(function (Claim $record): void {
                        /** @var User $actor */
                        $actor = Auth::user();
                        app(ClaimService::class)->cancel($record, $actor);

                        Notification::make()
                            ->title(__('hrppn.resources.my_claim.cancelled_notice'))
                            ->success()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMyClaims::route('/'),
            'create' => CreateMyClaim::route('/create'),
        ];
    }
}
