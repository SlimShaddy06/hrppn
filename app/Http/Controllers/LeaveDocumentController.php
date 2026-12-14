<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\LeaveApplication;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveDocumentController extends Controller
{
    public function download(int $application): StreamedResponse
    {
        app(BranchContext::class)->clear();

        /** @var LeaveApplication $record */
        $record = LeaveApplication::query()
            ->withoutGlobalScope('branch')
            ->findOrFail($application);

        app(PermissionRegistrar::class)->setPermissionsTeamId($record->branch_id);

        /** @var User|null $authUser */
        $authUser = Auth::user();
        if ($authUser !== null) {
            $authUser->unsetRelation('roles')->unsetRelation('permissions');
        }

        Gate::authorize('view', $record);

        if ($record->supporting_document_path === null) {
            abort(404);
        }

        $disk = Storage::disk($record->supporting_document_disk);

        if (! $disk->exists($record->supporting_document_path)) {
            abort(404);
        }

        return $disk->download($record->supporting_document_path);
    }
}
