<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\Pages;

use App\Exports\EmployeeTemplateExport;
use App\Filament\Resources\Employments\EmploymentResource;
use App\Imports\EmployeesImport;
use App\Models\Branch;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ListEmployments extends ListRecords
{
    protected static string $resource = EmploymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadTemplate')
                ->label(__('hrppn.resources.employment.actions.download_template'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn (): BinaryFileResponse => Excel::download(new EmployeeTemplateExport, 'hrppn-staff-template.xlsx')),

            Action::make('importExcel')
                ->label(__('hrppn.resources.employment.actions.import_excel'))
                ->icon('heroicon-o-arrow-up-tray')
                ->color('warning')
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

            CreateAction::make(),
        ];
    }
}
