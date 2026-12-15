<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\RelationManagers;

use App\Enums\DisciplinaryActionType;
use App\Enums\DisciplinaryCategory;
use App\Enums\DisciplinarySeverity;
use App\Enums\DisciplinaryStatus;
use App\Models\EmployeeDisciplinaryRecord;
use App\Models\Employment;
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

class DisciplinaryRecordsRelationManager extends RelationManager
{
    protected static string $relationship = 'disciplinaryRecords';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('hrppn.relations.disciplinary_records.title');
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
                TextInput::make('case_no')
                    ->label(__('hrppn.relations.disciplinary_records.case_no'))
                    ->maxLength(60),
                TextInput::make('title')
                    ->label(__('hrppn.relations.disciplinary_records.subject'))
                    ->required()
                    ->maxLength(255),
                DatePicker::make('incident_date')
                    ->label(__('hrppn.relations.disciplinary_records.incident_date'))
                    ->displayFormat('d/m/Y')
                    ->default(now())
                    ->required(),
                DatePicker::make('reported_date')
                    ->label(__('hrppn.relations.disciplinary_records.reported_date'))
                    ->displayFormat('d/m/Y')
                    ->default(now()),
                Select::make('category')
                    ->label(__('hrppn.relations.disciplinary_records.category'))
                    ->options(DisciplinaryCategory::options())
                    ->default(DisciplinaryCategory::Conduct->value)
                    ->required(),
                Select::make('action_type')
                    ->label(__('hrppn.relations.disciplinary_records.action_type'))
                    ->options(DisciplinaryActionType::options())
                    ->default(DisciplinaryActionType::VerbalWarning->value)
                    ->required(),
                Select::make('severity')
                    ->label(__('hrppn.relations.disciplinary_records.severity'))
                    ->options(DisciplinarySeverity::options())
                    ->default(DisciplinarySeverity::Minor->value)
                    ->required(),
                Select::make('status')
                    ->label(__('hrppn.relations.disciplinary_records.status'))
                    ->options(DisciplinaryStatus::options())
                    ->default(DisciplinaryStatus::Open->value)
                    ->required(),
                DatePicker::make('resolved_at')
                    ->label(__('hrppn.relations.disciplinary_records.resolved_at'))
                    ->displayFormat('d/m/Y'),
                Textarea::make('description')
                    ->label(__('hrppn.relations.disciplinary_records.description'))
                    ->rows(3)
                    ->columnSpanFull(),
                Textarea::make('resolution_notes')
                    ->label(__('hrppn.relations.disciplinary_records.resolution_notes'))
                    ->rows(2)
                    ->columnSpanFull(),
                FileUpload::make('attachment_path')
                    ->label(__('hrppn.relations.disciplinary_records.attachment'))
                    ->disk('private')
                    ->directory('employee-disciplinary')
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('incident_date', 'desc')
            ->columns([
                TextColumn::make('case_no')
                    ->label(__('hrppn.relations.disciplinary_records.case_no'))
                    ->badge()
                    ->color('gray')
                    ->placeholder('-'),
                TextColumn::make('incident_date')
                    ->label(__('hrppn.relations.disciplinary_records.incident_date'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y'))
                    ->sortable(),
                TextColumn::make('title')
                    ->label(__('hrppn.relations.disciplinary_records.subject'))
                    ->searchable(),
                TextColumn::make('action_type')
                    ->label(__('hrppn.relations.disciplinary_records.action_type'))
                    ->badge()
                    ->color('primary'),
                TextColumn::make('severity')
                    ->label(__('hrppn.relations.disciplinary_records.severity'))
                    ->badge()
                    ->color(fn (DisciplinarySeverity $state): string => $state->color()),
                TextColumn::make('status')
                    ->label(__('hrppn.relations.disciplinary_records.status'))
                    ->badge()
                    ->color(fn (DisciplinaryStatus $state): string => $state->color()),
            ])
            ->headerActions([
                CreateAction::make()
                    ->mutateDataUsing(function (array $data): array {
                        /** @var Employment $owner */
                        $owner = $this->getOwnerRecord();
                        $data['branch_id'] = $owner->branch_id;
                        $data['employee_id'] = $owner->employee_id;
                        $data['attachment_disk'] = 'private';

                        return $data;
                    }),
            ])
            ->recordActions([
                Action::make('download')
                    ->label(__('hrppn.relations.disciplinary_records.download_attachment'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (EmployeeDisciplinaryRecord $record): bool => filled($record->attachment_path))
                    ->url(fn (EmployeeDisciplinaryRecord $record): string => (string) $record->getSignedDownloadUrl())
                    ->openUrlInNewTab(),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
