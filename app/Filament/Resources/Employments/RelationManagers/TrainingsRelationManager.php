<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\RelationManagers;

use App\Enums\TrainingStatus;
use App\Enums\TrainingType;
use App\Models\EmployeeTraining;
use App\Models\Employment;
use App\Support\MoneyHelper;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class TrainingsRelationManager extends RelationManager
{
    protected static string $relationship = 'trainings';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('hrppn.relations.trainings.title');
    }

    public function isReadOnly(): bool
    {
        $owner = $this->getOwnerRecord();

        return parent::isReadOnly() || ($owner instanceof Employment && $owner->is_archived);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->label(__('hrppn.relations.trainings.course_title'))
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
                TextInput::make('provider')
                    ->label(__('hrppn.relations.trainings.provider'))
                    ->maxLength(255),
                TextInput::make('certificate_no')
                    ->label(__('hrppn.relations.trainings.certificate_no'))
                    ->maxLength(80),
                Select::make('training_type')
                    ->label(__('hrppn.relations.trainings.training_type'))
                    ->options(TrainingType::options())
                    ->default(TrainingType::External->value)
                    ->required(),
                Select::make('status')
                    ->label(__('hrppn.relations.trainings.status'))
                    ->options(TrainingStatus::options())
                    ->default(TrainingStatus::Completed->value)
                    ->required(),
                DatePicker::make('start_date')
                    ->label(__('hrppn.relations.trainings.start_date'))
                    ->displayFormat('d/m/Y'),
                DatePicker::make('end_date')
                    ->label(__('hrppn.relations.trainings.end_date'))
                    ->displayFormat('d/m/Y'),
                TextInput::make('duration_hours')
                    ->label(__('hrppn.relations.trainings.duration_hours'))
                    ->numeric()
                    ->minValue(0)
                    ->step(0.5),
                TextInput::make('cost_rm')
                    ->label(__('hrppn.relations.trainings.cost_rm'))
                    ->numeric()
                    ->minValue(0)
                    ->default('0.00')
                    ->prefix('RM'),
                DatePicker::make('expires_at')
                    ->label(__('hrppn.relations.trainings.expires_at'))
                    ->displayFormat('d/m/Y'),
                FileUpload::make('certificate_path')
                    ->label(__('hrppn.relations.trainings.certificate_file'))
                    ->disk('private')
                    ->directory('employee-trainings')
                    ->storeFileNamesIn('original_filename')
                    ->columnSpanFull(),
                Textarea::make('notes')
                    ->label(__('hrppn.relations.trainings.notes'))
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('start_date', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label(__('hrppn.relations.trainings.course_title'))
                    ->searchable(),
                TextColumn::make('provider')
                    ->label(__('hrppn.relations.trainings.provider'))
                    ->placeholder('-'),
                TextColumn::make('training_type')
                    ->label(__('hrppn.relations.trainings.training_type'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('start_date')
                    ->label(__('hrppn.relations.trainings.start_date'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y'))
                    ->placeholder('-'),
                TextColumn::make('duration_hours')
                    ->label(__('hrppn.relations.trainings.duration_hours'))
                    ->placeholder('-'),
                TextColumn::make('status')
                    ->label(__('hrppn.relations.trainings.status'))
                    ->badge()
                    ->color(fn (TrainingStatus $state): string => $state->color()),
            ])
            ->headerActions([
                CreateAction::make()
                    ->mutateDataUsing(fn (array $data): array => $this->transformTrainingData($data)),
            ])
            ->recordActions([
                Action::make('download')
                    ->label(__('hrppn.relations.trainings.download_certificate'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (EmployeeTraining $record): bool => filled($record->certificate_path))
                    ->url(fn (EmployeeTraining $record): string => (string) $record->getSignedDownloadUrl())
                    ->openUrlInNewTab(),
                EditAction::make()
                    ->mutateRecordDataUsing(function (array $data): array {
                        $data['cost_rm'] = MoneyHelper::toRinggitString((int) ($data['cost_sen'] ?? 0));

                        return $data;
                    })
                    ->mutateDataUsing(fn (array $data): array => $this->transformTrainingData($data)),
                DeleteAction::make(),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function transformTrainingData(array $data): array
    {
        /** @var Employment $owner */
        $owner = $this->getOwnerRecord();
        $data['branch_id'] = $owner->branch_id;
        $data['employee_id'] = $owner->employee_id;
        $data['certificate_disk'] = 'private';
        $data['cost_sen'] = MoneyHelper::toCents($data['cost_rm'] ?? 0);

        if (empty($data['original_filename']) && ! empty($data['certificate_path'])) {
            $data['original_filename'] = basename((string) $data['certificate_path']);
        }

        unset($data['cost_rm']);

        return $data;
    }
}
