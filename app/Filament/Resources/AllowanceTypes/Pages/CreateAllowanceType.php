<?php

declare(strict_types=1);

namespace App\Filament\Resources\AllowanceTypes\Pages;

use App\Filament\Resources\AllowanceTypes\AllowanceTypeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAllowanceType extends CreateRecord
{
    protected static string $resource = AllowanceTypeResource::class;
}
