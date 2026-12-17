<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\Support;

use App\Models\Department;
use App\Models\Position;
use App\Support\BranchContext;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;

final class OrganizationQuickSelect
{
    public static function configureDepartmentSelect(Select $select): Select
    {
        return $select
            ->createOptionAction(fn (Action $action): Action => $action
                ->visible(fn (): bool => Gate::allows('create', Department::class))
                ->modalHeading(__('hrppn.resources.department.quick_create_title'))
                ->modalWidth(Width::Medium))
            ->createOptionForm([
                TextInput::make('name_ms')
                    ->label(__('hrppn.resources.department.fields.name_ms'))
                    ->required()
                    ->maxLength(255),

                TextInput::make('name_en')
                    ->label(__('hrppn.resources.department.fields.name_en'))
                    ->helperText(__('hrppn.resources.department.helpers.name_en_auto'))
                    ->maxLength(255),

                TextInput::make('code')
                    ->label(__('hrppn.resources.department.fields.code'))
                    ->helperText(__('hrppn.resources.department.helpers.code_auto'))
                    ->maxLength(30)
                    ->unique(
                        table: 'departments',
                        column: 'code',
                        modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('branch_id', app(BranchContext::class)->id()),
                    ),
            ])
            ->createOptionUsing(function (array $data): int {
                $branchId = app(BranchContext::class)->id();
                $nameMs = trim((string) ($data['name_ms'] ?? ''));
                $nameEn = filled($data['name_en'] ?? null) ? trim((string) $data['name_en']) : $nameMs;
                $code = self::resolveUniqueCode(
                    modelClass: Department::class,
                    branchId: $branchId,
                    rawCode: isset($data['code']) && is_string($data['code']) ? $data['code'] : null,
                    fallbackName: $nameMs,
                    defaultPrefix: 'DEPT',
                );

                /** @var Department $department */
                $department = Department::query()->create([
                    'branch_id' => $branchId,
                    'code' => $code,
                    'name_ms' => $nameMs,
                    'name_en' => $nameEn,
                    'is_active' => true,
                ]);

                return $department->getKey();
            });
    }

    public static function configurePositionSelect(Select $select): Select
    {
        return $select
            ->createOptionAction(fn (Action $action): Action => $action
                ->visible(fn (): bool => Gate::allows('create', Position::class))
                ->modalHeading(__('hrppn.resources.position.quick_create_title'))
                ->modalWidth(Width::Medium))
            ->createOptionForm([
                TextInput::make('name_ms')
                    ->label(__('hrppn.resources.position.fields.name_ms'))
                    ->required()
                    ->maxLength(255),

                TextInput::make('name_en')
                    ->label(__('hrppn.resources.position.fields.name_en'))
                    ->helperText(__('hrppn.resources.position.helpers.name_en_auto'))
                    ->maxLength(255),

                TextInput::make('code')
                    ->label(__('hrppn.resources.position.fields.code'))
                    ->helperText(__('hrppn.resources.position.helpers.code_auto'))
                    ->maxLength(30)
                    ->unique(
                        table: 'positions',
                        column: 'code',
                        modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('branch_id', app(BranchContext::class)->id()),
                    ),

                Select::make('department_id')
                    ->label(__('hrppn.resources.position.fields.department'))
                    ->options(fn (): array => Department::query()
                        ->orderBy('name_ms')
                        ->get()
                        ->pluck('localized_name', 'id')
                        ->all())
                    ->searchable()
                    ->nullable(),
            ])
            ->createOptionUsing(function (array $data): int {
                $branchId = app(BranchContext::class)->id();
                $nameMs = trim((string) ($data['name_ms'] ?? ''));
                $nameEn = filled($data['name_en'] ?? null) ? trim((string) $data['name_en']) : $nameMs;
                $code = self::resolveUniqueCode(
                    modelClass: Position::class,
                    branchId: $branchId,
                    rawCode: isset($data['code']) && is_string($data['code']) ? $data['code'] : null,
                    fallbackName: $nameMs,
                    defaultPrefix: 'POS',
                );

                /** @var Position $position */
                $position = Position::query()->create([
                    'branch_id' => $branchId,
                    'department_id' => filled($data['department_id'] ?? null) ? (int) $data['department_id'] : null,
                    'code' => $code,
                    'name_ms' => $nameMs,
                    'name_en' => $nameEn,
                    'approved_headcount' => 1,
                    'is_active' => true,
                ]);

                return $position->getKey();
            });
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private static function resolveUniqueCode(
        string $modelClass,
        ?int $branchId,
        ?string $rawCode,
        string $fallbackName,
        string $defaultPrefix,
    ): string {
        $trimmed = trim((string) $rawCode);
        if ($trimmed !== '') {
            return Str::upper(Str::limit($trimmed, 30, ''));
        }

        $words = preg_split('/\s+/', trim(Str::ascii($fallbackName))) ?: [];
        $initials = collect($words)
            ->map(static fn (string $word): string => preg_replace('/[^A-Za-z0-9]/', '', $word) ?? '')
            ->filter(static fn (string $word): bool => $word !== '')
            ->map(static fn (string $word): string => Str::upper(Str::substr($word, 0, 1)))
            ->implode('');

        $base = $initials !== '' ? Str::limit($initials, 10, '') : $defaultPrefix;
        if (strlen($base) < 2) {
            $cleaned = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($fallbackName)) ?? '');
            $base = $cleaned !== '' ? Str::limit($cleaned, 10, '') : $defaultPrefix;
        }

        $candidate = $base;
        $counter = 1;

        while (self::codeExists($modelClass, $branchId, $candidate)) {
            $suffix = '-'.$counter;
            $candidate = Str::limit($base, 30 - strlen($suffix), '').$suffix;
            $counter++;
        }

        return $candidate;
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private static function codeExists(string $modelClass, ?int $branchId, string $code): bool
    {
        $query = $modelClass::query()
            ->withoutGlobalScopes()
            ->where('code', $code);

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return $query->exists();
    }
}
