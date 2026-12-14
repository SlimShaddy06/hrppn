<?php

declare(strict_types=1);

namespace App\Filament\Resources\MyOvertimes\Pages;

use App\Filament\Resources\MyOvertimes\MyOvertimeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMyOvertimes extends ListRecords
{
    protected static string $resource = MyOvertimeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('hrppn.resources.my_overtime.apply_action')),
        ];
    }
}
