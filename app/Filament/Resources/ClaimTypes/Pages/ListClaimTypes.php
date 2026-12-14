<?php

declare(strict_types=1);

namespace App\Filament\Resources\ClaimTypes\Pages;

use App\Filament\Resources\ClaimTypes\ClaimTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListClaimTypes extends ListRecords
{
    protected static string $resource = ClaimTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
