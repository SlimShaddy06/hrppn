<?php

declare(strict_types=1);

namespace App\Filament\Resources\BranchTransfers\Pages;

use App\Filament\Resources\BranchTransfers\BranchTransferResource;
use Filament\Resources\Pages\ListRecords;

class ListBranchTransfers extends ListRecords
{
    protected static string $resource = BranchTransferResource::class;
}
