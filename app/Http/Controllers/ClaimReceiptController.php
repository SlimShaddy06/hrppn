<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ClaimItem;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClaimReceiptController extends Controller
{
    public function download(Request $request, int $claimItem): StreamedResponse
    {
        app(BranchContext::class)->clear();

        /** @var ClaimItem $item */
        $item = ClaimItem::query()
            ->with('claim')
            ->findOrFail($claimItem);

        $claim = $item->claim;
        app(PermissionRegistrar::class)->setPermissionsTeamId($claim->branch_id);

        /** @var User|null $authUser */
        $authUser = Auth::user();
        if ($authUser !== null) {
            $authUser->unsetRelation('roles')->unsetRelation('permissions');
        }

        Gate::authorize('view', $claim);

        if ($item->receipt_path === null || ! Storage::disk($item->receipt_disk)->exists($item->receipt_path)) {
            abort(404);
        }

        if ($request->boolean('inline')) {
            return Storage::disk($item->receipt_disk)->response($item->receipt_path);
        }

        return Storage::disk($item->receipt_disk)->download($item->receipt_path);
    }
}
