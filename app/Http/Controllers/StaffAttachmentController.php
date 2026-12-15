<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\EmployeeDisciplinaryRecord;
use App\Models\EmployeeTraining;
use App\Support\BranchContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StaffAttachmentController extends Controller
{
    public function downloadTrainingCertificate(int $training): StreamedResponse
    {
        app(BranchContext::class)->clear();

        /** @var EmployeeTraining $record */
        $record = EmployeeTraining::query()
            ->withoutGlobalScope('branch')
            ->findOrFail($training);

        Gate::authorize('view', $record);

        if (blank($record->certificate_path)) {
            abort(404);
        }

        $disk = Storage::disk($record->certificate_disk ?: 'private');

        if (! $disk->exists($record->certificate_path)) {
            abort(404);
        }

        return $disk->download(
            $record->certificate_path,
            $record->original_filename ?: basename($record->certificate_path),
        );
    }

    public function downloadDisciplinaryAttachment(int $record): StreamedResponse
    {
        app(BranchContext::class)->clear();

        /** @var EmployeeDisciplinaryRecord $disciplinary */
        $disciplinary = EmployeeDisciplinaryRecord::query()
            ->withoutGlobalScope('branch')
            ->findOrFail($record);

        Gate::authorize('view', $disciplinary);

        if (blank($disciplinary->attachment_path)) {
            abort(404);
        }

        $disk = Storage::disk($disciplinary->attachment_disk ?: 'private');

        if (! $disk->exists($disciplinary->attachment_path)) {
            abort(404);
        }

        return $disk->download($disciplinary->attachment_path);
    }
}
