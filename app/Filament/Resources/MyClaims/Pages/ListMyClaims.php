<?php

declare(strict_types=1);

namespace App\Filament\Resources\MyClaims\Pages;

use App\Filament\Resources\MyClaims\MyClaimResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMyClaims extends ListRecords
{
    protected static string $resource = MyClaimResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('hrppn.resources.my_claim.apply_action')),
        ];
    }
}
