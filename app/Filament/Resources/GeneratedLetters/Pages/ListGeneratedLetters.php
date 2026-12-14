<?php

declare(strict_types=1);

namespace App\Filament\Resources\GeneratedLetters\Pages;

use App\Enums\EmploymentStatus;
use App\Filament\Resources\GeneratedLetters\GeneratedLetterResource;
use App\Models\Employment;
use App\Models\LetterTemplate;
use App\Services\Letter\LetterGeneratorService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListGeneratedLetters extends ListRecords
{
    protected static string $resource = GeneratedLetterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generate_letter')
                ->label(__('hrppn.resources.generated_letter.actions.generate'))
                ->icon('heroicon-o-document-plus')
                ->color('primary')
                ->schema([
                    Select::make('employment_id')
                        ->label(__('hrppn.resources.generated_letter.fields.employee'))
                        ->options(fn (): array => Employment::query()
                            ->with('employee')
                            ->where('is_archived', false)
                            ->whereIn('status', [EmploymentStatus::Active->value, EmploymentStatus::Terminated->value])
                            ->orderBy('staff_no')
                            ->get()
                            ->mapWithKeys(fn (Employment $emp): array => [$emp->getKey() => "{$emp->staff_no} — {$emp->employee->full_name}"])
                            ->all())
                        ->searchable()
                        ->required(),
                    Select::make('letter_template_id')
                        ->label(__('hrppn.resources.letter_template.label'))
                        ->options(fn (): array => LetterTemplate::query()
                            ->where('is_active', true)
                            ->get()
                            ->mapWithKeys(fn (LetterTemplate $t): array => [$t->getKey() => $t->localized_name])
                            ->all())
                        ->required(),
                    Select::make('locale')
                        ->label(__('hrppn.resources.generated_letter.fields.locale'))
                        ->options(['ms' => 'Bahasa Melayu', 'en' => 'English'])
                        ->default(app()->getLocale())
                        ->required(),
                    DatePicker::make('issued_date')
                        ->label(__('hrppn.resources.generated_letter.fields.issued_date'))
                        ->default(now()->toDateString())
                        ->required(),
                    Toggle::make('attach_to_file')
                        ->label(__('hrppn.resources.generated_letter.fields.attach_to_file'))
                        ->default(true),
                ])
                ->action(function (array $data): void {
                    /** @var Employment $employment */
                    $employment = Employment::query()->findOrFail((int) $data['employment_id']);
                    /** @var LetterTemplate $template */
                    $template = LetterTemplate::query()->findOrFail((int) $data['letter_template_id']);

                    $letter = app(LetterGeneratorService::class)->generate(
                        employment: $employment,
                        template: $template,
                        locale: (string) $data['locale'],
                        issuedDate: CarbonImmutable::parse((string) $data['issued_date']),
                        attachToPersonnelFile: (bool) ($data['attach_to_file'] ?? true),
                    );

                    Notification::make()
                        ->title(__('hrppn.resources.generated_letter.actions.generated_notice', ['ref' => $letter->reference_no]))
                        ->success()
                        ->send();
                }),
        ];
    }
}
