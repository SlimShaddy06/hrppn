<?php

declare(strict_types=1);

namespace App\Filament\Resources\AttendanceLogs\Pages;

use App\Filament\Resources\AttendanceLogs\AttendanceLogResource;
use App\Models\Branch;
use App\Services\Attendance\AttendanceService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;

class ListAttendanceLogs extends ListRecords
{
    protected static string $resource = AttendanceLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importBiometric')
                ->label(__('hrppn.resources.attendance_log.actions.import_csv'))
                ->icon('heroicon-o-arrow-up-tray')
                ->color('primary')
                ->schema([
                    FileUpload::make('file')
                        ->label(__('hrppn.resources.attendance_log.actions.csv_file'))
                        ->disk('private')
                        ->directory('attendance-imports')
                        ->acceptedFileTypes(['text/csv', 'text/plain'])
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $tenant = Filament::getTenant();
                    if (! $tenant instanceof Branch) {
                        return;
                    }

                    $path = (string) $data['file'];
                    $content = Storage::disk('private')->get($path);
                    $result = app(AttendanceService::class)->importBiometricCsv($tenant, $content);
                    Storage::disk('private')->delete($path);

                    Notification::make()
                        ->title(__('hrppn.resources.attendance_log.actions.imported_notice', [
                            'count' => $result['imported'],
                            'errors' => count($result['errors']),
                        ]))
                        ->status(count($result['errors']) > 0 ? 'warning' : 'success')
                        ->send();
                }),
        ];
    }
}
