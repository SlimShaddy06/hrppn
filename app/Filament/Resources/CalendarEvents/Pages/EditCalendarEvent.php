<?php

declare(strict_types=1);

namespace App\Filament\Resources\CalendarEvents\Pages;

use App\Enums\SystemRole;
use App\Filament\Resources\CalendarEvents\CalendarEventResource;
use App\Models\CalendarEvent;
use App\Models\User;
use App\Support\BranchContext;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;

class EditCalendarEvent extends EditRecord
{
    protected static string $resource = CalendarEventResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        $isGlobal = (bool) ($data['is_global'] ?? false);
        unset($data['is_global']);

        if ($user !== null && ($user->isStateWideUser() || $user->hasAnyBranchRole([SystemRole::HrPpn->value]))) {
            $existingBranchId = $this->record instanceof CalendarEvent
                ? $this->record->branch_id
                : null;
            $data['branch_id'] = $isGlobal ? null : ($existingBranchId ?? app(BranchContext::class)->id());
        } else {
            $data['branch_id'] = app(BranchContext::class)->id();
        }

        return $data;
    }
}
