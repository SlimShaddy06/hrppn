<?php

declare(strict_types=1);

namespace App\Filament\Resources\CalendarEvents\Pages;

use App\Enums\SystemRole;
use App\Filament\Resources\CalendarEvents\CalendarEventResource;
use App\Models\User;
use App\Support\BranchContext;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateCalendarEvent extends CreateRecord
{
    protected static string $resource = CalendarEventResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        $isGlobal = (bool) ($data['is_global'] ?? false);
        unset($data['is_global']);

        $canGlobal = $user !== null && ($user->isStateWideUser() || $user->hasAnyBranchRole([SystemRole::HrPpn->value]));
        $data['branch_id'] = ($isGlobal && $canGlobal)
            ? null
            : app(BranchContext::class)->id();

        return $data;
    }
}
