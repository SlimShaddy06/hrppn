<?php

declare(strict_types=1);

namespace App\Filament\Resources\ProfileUpdateRequests\Pages;

use App\Filament\Resources\ProfileUpdateRequests\ProfileUpdateRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListProfileUpdateRequests extends ListRecords
{
    protected static string $resource = ProfileUpdateRequestResource::class;
}
