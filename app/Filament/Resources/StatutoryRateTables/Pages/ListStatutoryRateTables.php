<?php

declare(strict_types=1);

namespace App\Filament\Resources\StatutoryRateTables\Pages;

use App\Filament\Resources\StatutoryRateTables\StatutoryRateTableResource;
use Filament\Resources\Pages\ListRecords;

class ListStatutoryRateTables extends ListRecords
{
    protected static string $resource = StatutoryRateTableResource::class;
}
