<?php

declare(strict_types=1);

namespace App\Filament\Resources\GeneratedLetters;

use App\Enums\SystemRole;
use App\Filament\Resources\GeneratedLetters\Pages\ListGeneratedLetters;
use App\Models\GeneratedLetter;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;

class GeneratedLetterResource extends Resource
{
    protected static ?string $model = GeneratedLetter::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-envelope-open';

    protected static ?int $navigationSort = 10;

    protected static bool $shouldRegisterNavigation = false;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.generated_letter.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.generated_letter.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.hr');
    }

    public static function canViewAny(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return parent::canViewAny()
            && $user !== null
            && ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value]));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['employment', 'employee', 'letterTemplate']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('reference_no')->label(__('hrppn.resources.generated_letter.fields.reference_no'))->searchable(),
                TextColumn::make('employment.staff_no')->label(__('hrppn.resources.generated_letter.fields.staff_no'))->searchable(),
                TextColumn::make('employee.full_name')->label(__('hrppn.resources.generated_letter.fields.employee'))->searchable(),
                TextColumn::make('subject')->label(__('hrppn.resources.generated_letter.fields.subject'))->wrap(),
                TextColumn::make('issued_date')->label(__('hrppn.resources.generated_letter.fields.issued_date'))->date(config('hrppn.formatting.date', 'd/m/Y')),
            ])
            ->recordActions([
                Action::make('download')
                    ->label(__('hrppn.resources.generated_letter.actions.download_pdf'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (GeneratedLetter $record): string => URL::temporarySignedRoute(
                        'letters.download',
                        now()->addMinutes(15),
                        ['letter' => $record->getKey()],
                    ))
                    ->openUrlInNewTab(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGeneratedLetters::route('/'),
        ];
    }
}
