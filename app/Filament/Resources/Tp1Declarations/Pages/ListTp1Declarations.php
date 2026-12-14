<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tp1Declarations\Pages;

use App\Filament\Resources\Tp1Declarations\Tp1DeclarationResource;
use Filament\Resources\Pages\ListRecords;

class ListTp1Declarations extends ListRecords
{
    protected static string $resource = Tp1DeclarationResource::class;
}
