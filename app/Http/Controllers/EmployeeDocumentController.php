<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\EmployeeDocument;
use App\Support\BranchContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeDocumentController extends Controller
{
    public function download(int $document): StreamedResponse
    {
        // Signed download routes operate outside tenant URL prefixes; clear any residual context.
        app(BranchContext::class)->clear();

        /** @var EmployeeDocument $record */
        $record = EmployeeDocument::query()
            ->withoutGlobalScope('branch')
            ->findOrFail($document);

        Gate::authorize('view', $record);

        $disk = Storage::disk($record->disk);

        if (! $disk->exists($record->file_path)) {
            abort(404);
        }

        return $disk->download($record->file_path, $record->original_filename);
    }
}
