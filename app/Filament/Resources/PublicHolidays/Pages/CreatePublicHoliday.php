<?php

declare(strict_types=1);

namespace App\Filament\Resources\PublicHolidays\Pages;

use App\Filament\Resources\PublicHolidays\PublicHolidayResource;
use App\Models\User;
use App\Support\BranchContext;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreatePublicHoliday extends CreateRecord
{
    protected static string $resource = PublicHolidayResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user !== null && ! $user->isSuperAdmin()) {
            $data['branch_id'] = app(BranchContext::class)->id();
        }

        return $data;
    }
}
