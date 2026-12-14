<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\GeneratedLetter;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LetterDownloadController extends Controller
{
    public function download(int $letter): StreamedResponse
    {
        app(BranchContext::class)->clear();

        /** @var GeneratedLetter $record */
        $record = GeneratedLetter::query()
            ->withoutGlobalScope('branch')
            ->findOrFail($letter);

        app(PermissionRegistrar::class)->setPermissionsTeamId($record->branch_id);

        /** @var User|null $authUser */
        $authUser = Auth::user();
        if ($authUser !== null) {
            $authUser->unsetRelation('roles')->unsetRelation('permissions');
        }

        Gate::authorize('view', $record);

        if ($record->pdf_path === null || ! Storage::disk($record->pdf_disk)->exists($record->pdf_path)) {
            abort(404);
        }

        return Storage::disk($record->pdf_disk)->download($record->pdf_path);
    }
}
