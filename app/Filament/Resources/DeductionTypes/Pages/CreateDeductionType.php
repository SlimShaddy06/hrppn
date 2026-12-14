<?php

declare(strict_types=1);

namespace App\Filament\Resources\DeductionTypes\Pages;

use App\Filament\Resources\DeductionTypes\DeductionTypeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDeductionType extends CreateRecord
{
    protected static string $resource = DeductionTypeResource::class;
}
