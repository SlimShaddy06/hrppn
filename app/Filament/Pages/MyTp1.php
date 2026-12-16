<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\Tp1Status;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\Tp1Declaration;
use App\Models\User;
use App\Support\MoneyHelper;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * @property Schema $form
 */
class MyTp1 extends Page
{
    protected string $view = 'filament.pages.my-tp1';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?int $navigationSort = 3;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('hrppn.my_tp1.nav_label');
    }

    public function getTitle(): string|Htmlable
    {
        return __('hrppn.my_tp1.title');
    }

    public static function getNavigationGroup(): ?string
    {
        return User::personalNavigationGroup('hrppn.nav.groups.payroll');
    }

    public static function getNavigationSort(): ?int
    {
        return User::personalNavigationSort(3, 6);
    }

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return false;
        }

        return Employee::query()
            ->withoutGlobalScope('branch')
            ->where('user_id', $user->getKey())
            ->exists();
    }

    public function mount(): void
    {
        $year = (int) now()->year;
        $this->loadForYear($year);
    }

    public function loadForYear(int $year): void
    {
        $employment = $this->resolveActiveEmployment();
        $existing = $employment !== null
            ? Tp1Declaration::query()
                ->withoutGlobalScope('branch')
                ->where('employment_id', $employment->getKey())
                ->where('year', $year)
                ->first()
            : null;

        $this->form->fill([
            'year' => $year,
            'medical_parents_rm' => MoneyHelper::toRinggitString($existing->medical_parents_sen ?? 0),
            'disabled_equipment_rm' => MoneyHelper::toRinggitString($existing->disabled_equipment_sen ?? 0),
            'education_fees_rm' => MoneyHelper::toRinggitString($existing->education_fees_sen ?? 0),
            'lifestyle_rm' => MoneyHelper::toRinggitString($existing->lifestyle_sen ?? 0),
            'life_insurance_rm' => MoneyHelper::toRinggitString($existing->life_insurance_sen ?? 0),
            'medical_insurance_rm' => MoneyHelper::toRinggitString($existing->medical_insurance_sen ?? 0),
            'sspn_rm' => MoneyHelper::toRinggitString($existing->sspn_sen ?? 0),
            'other_relief_rm' => MoneyHelper::toRinggitString($existing->other_relief_sen ?? 0),
            'notes' => $existing?->notes,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $years = collect(range((int) now()->year - 1, (int) now()->year + 1))
            ->mapWithKeys(fn (int $y): array => [$y => (string) $y])
            ->all();

        return $schema
            ->components([
                Section::make(__('hrppn.my_tp1.form_heading'))
                    ->description(__('hrppn.my_tp1.form_helper'))
                    ->columns(2)
                    ->schema([
                        Select::make('year')
                            ->label(__('hrppn.resources.tp1.fields.year'))
                            ->options($years)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (?int $state) => $state ? $this->loadForYear((int) $state) : null)
                            ->columnSpanFull(),

                        TextInput::make('medical_parents_rm')
                            ->label(__('hrppn.resources.tp1.fields.medical_parents'))
                            ->numeric()->minValue(0)->maxValue(8000)->prefix('RM')->default('0.00'),

                        TextInput::make('disabled_equipment_rm')
                            ->label(__('hrppn.resources.tp1.fields.disabled_equipment'))
                            ->numeric()->minValue(0)->maxValue(6000)->prefix('RM')->default('0.00'),

                        TextInput::make('education_fees_rm')
                            ->label(__('hrppn.resources.tp1.fields.education_fees'))
                            ->numeric()->minValue(0)->maxValue(7000)->prefix('RM')->default('0.00'),

                        TextInput::make('lifestyle_rm')
                            ->label(__('hrppn.resources.tp1.fields.lifestyle'))
                            ->numeric()->minValue(0)->maxValue(3500)->prefix('RM')->default('0.00'),

                        TextInput::make('life_insurance_rm')
                            ->label(__('hrppn.resources.tp1.fields.life_insurance'))
                            ->numeric()->minValue(0)->maxValue(3000)->prefix('RM')->default('0.00'),

                        TextInput::make('medical_insurance_rm')
                            ->label(__('hrppn.resources.tp1.fields.medical_insurance'))
                            ->numeric()->minValue(0)->maxValue(3000)->prefix('RM')->default('0.00'),

                        TextInput::make('sspn_rm')
                            ->label(__('hrppn.resources.tp1.fields.sspn'))
                            ->numeric()->minValue(0)->maxValue(8000)->prefix('RM')->default('0.00'),

                        TextInput::make('other_relief_rm')
                            ->label(__('hrppn.resources.tp1.fields.other_relief'))
                            ->numeric()->minValue(0)->prefix('RM')->default('0.00'),

                        Textarea::make('notes')
                            ->label(__('hrppn.common.notes'))
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ])
            ->statePath('data');
    }

    public function submit(): void
    {
        $employment = $this->resolveActiveEmployment();
        /** @var User|null $user */
        $user = Auth::user();
        if ($employment === null || $user === null) {
            return;
        }

        $state = $this->form->getState();
        $year = (int) ($state['year'] ?? now()->year);

        Tp1Declaration::query()->withoutGlobalScope('branch')->updateOrCreate(
            ['employment_id' => $employment->getKey(), 'year' => $year],
            [
                'branch_id' => $employment->branch_id,
                'employee_id' => $employment->employee_id,
                'user_id' => $user->getKey(),
                'medical_parents_sen' => MoneyHelper::toCents($state['medical_parents_rm'] ?? 0),
                'disabled_equipment_sen' => MoneyHelper::toCents($state['disabled_equipment_rm'] ?? 0),
                'education_fees_sen' => MoneyHelper::toCents($state['education_fees_rm'] ?? 0),
                'lifestyle_sen' => MoneyHelper::toCents($state['lifestyle_rm'] ?? 0),
                'life_insurance_sen' => MoneyHelper::toCents($state['life_insurance_rm'] ?? 0),
                'medical_insurance_sen' => MoneyHelper::toCents($state['medical_insurance_rm'] ?? 0),
                'sspn_sen' => MoneyHelper::toCents($state['sspn_rm'] ?? 0),
                'other_relief_sen' => MoneyHelper::toCents($state['other_relief_rm'] ?? 0),
                'notes' => $state['notes'] ?? null,
                'status' => Tp1Status::Pending,
                'reviewed_by' => null,
                'reviewed_at' => null,
                'decision_notes' => null,
            ],
        );

        Notification::make()
            ->title(__('hrppn.my_tp1.submitted_notice'))
            ->success()
            ->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $employment = $this->resolveActiveEmployment();
        $declarations = $employment !== null
            ? Tp1Declaration::query()
                ->withoutGlobalScope('branch')
                ->where('employment_id', $employment->getKey())
                ->orderByDesc('year')
                ->get()
            : collect();

        return [
            'employment' => $employment,
            'declarations' => $declarations,
        ];
    }

    protected function resolveActiveEmployment(): ?Employment
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return null;
        }

        return Employment::query()
            ->withoutGlobalScope('branch')
            ->with('employee')
            ->where('is_archived', false)
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $user->getKey()))
            ->first();
    }
}
