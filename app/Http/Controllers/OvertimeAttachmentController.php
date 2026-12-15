<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\OvertimeRequest;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OvertimeAttachmentController extends Controller
{
    public function download(Request $request, int $overtimeRequest): StreamedResponse
    {
        app(BranchContext::class)->clear();

        /** @var OvertimeRequest $record */
        $record = OvertimeRequest::query()
            ->withoutGlobalScope('branch')
            ->findOrFail($overtimeRequest);

        app(PermissionRegistrar::class)->setPermissionsTeamId($record->branch_id);

        /** @var User|null $authUser */
        $authUser = Auth::user();
        if ($authUser !== null) {
            $authUser->unsetRelation('roles')->unsetRelation('permissions');
        }

        Gate::authorize('view', $record);

        if ($record->attachment_path === null || ! Storage::disk($record->attachment_disk)->exists($record->attachment_path)) {
            abort(404);
        }

        if ($request->boolean('inline')) {
            return Storage::disk($record->attachment_disk)->response($record->attachment_path);
        }

        return Storage::disk($record->attachment_disk)->download($record->attachment_path);
    }
}
