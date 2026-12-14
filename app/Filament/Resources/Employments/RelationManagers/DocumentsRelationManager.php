<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\RelationManagers;

use App\Enums\DocumentCategory;
use App\Models\EmployeeDocument;
use App\Models\Employment;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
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
use Illuminate\Support\Facades\Storage;

class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('hrppn.relations.documents.title');
    }

    public static function getIcon(Model $ownerRecord, string $pageClass): string
    {
        return 'heroicon-o-folder-open';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('category')
                    ->label(__('hrppn.relations.documents.category'))
                    ->options(DocumentCategory::options())
                    ->default(DocumentCategory::Other->value)
                    ->required(),
                TextInput::make('title')
                    ->label(__('hrppn.relations.documents.title_field'))
                    ->required()
                    ->maxLength(255),
                DatePicker::make('expires_at')
                    ->label(__('hrppn.relations.documents.expires_at'))
                    ->displayFormat('d/m/Y'),
                FileUpload::make('file_path')
                    ->label(__('hrppn.relations.documents.file'))
                    ->disk('private')
                    ->directory('employee-documents')
                    ->storeFileNamesIn('original_filename')
                    ->required()
                    ->columnSpanFull(),
                Textarea::make('notes')
                    ->label(__('hrppn.common.notes'))
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('category')
                    ->label(__('hrppn.relations.documents.category'))
                    ->badge()
                    ->color('primary'),
                TextColumn::make('title')
                    ->label(__('hrppn.relations.documents.title_field'))
                    ->searchable(),
                TextColumn::make('original_filename')
                    ->label(__('hrppn.relations.documents.file_name')),
                TextColumn::make('expires_at')
                    ->label(__('hrppn.relations.documents.expires_at'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y'))
                    ->placeholder('-'),
                TextColumn::make('expiry_status')
                    ->label(__('hrppn.relations.documents.expiry_status'))
                    ->state(function (EmployeeDocument $record): string {
                        if ($record->isExpired()) {
                            return __('hrppn.relations.documents.expired');
                        }
                        if ($record->isExpiringSoon()) {
                            return __('hrppn.relations.documents.expiring_soon');
                        }

                        return __('hrppn.relations.documents.valid');
                    })
                    ->badge()
                    ->color(function (EmployeeDocument $record): string {
                        if ($record->isExpired()) {
                            return 'danger';
                        }

                        return $record->isExpiringSoon() ? 'warning' : 'success';
                    }),
            ])
            ->headerActions([
                CreateAction::make()
                    ->visible(function (): bool {
                        $owner = $this->getOwnerRecord();

                        return $owner instanceof Employment && ! $owner->is_archived;
                    })
                    ->mutateDataUsing(function (array $data): array {
                        /** @var Employment $owner */
                        $owner = $this->getOwnerRecord();
                        $data['branch_id'] = $owner->branch_id;
                        $data['employee_id'] = $owner->employee_id;
                        $data['disk'] = 'private';

                        $filePath = (string) ($data['file_path'] ?? '');
                        if ($filePath !== '' && Storage::disk('private')->exists($filePath)) {
                            $data['file_size'] = Storage::disk('private')->size($filePath);
                            $data['mime_type'] = Storage::disk('private')->mimeType($filePath) ?: null;
                        }
                        if (empty($data['original_filename'])) {
                            $data['original_filename'] = basename($filePath);
                        }

                        return $data;
                    }),
            ])
            ->recordActions([
                Action::make('download')
                    ->label(__('hrppn.relations.documents.download'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (EmployeeDocument $record): string => $record->getSignedDownloadUrl())
                    ->openUrlInNewTab(),
                DeleteAction::make()
                    ->visible(function (): bool {
                        $owner = $this->getOwnerRecord();

                        return $owner instanceof Employment && ! $owner->is_archived;
                    }),
            ]);
    }
}
