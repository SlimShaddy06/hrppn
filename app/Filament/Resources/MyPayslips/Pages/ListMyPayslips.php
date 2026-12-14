<?php

declare(strict_types=1);

namespace App\Filament\Resources\MyPayslips\Pages;

use App\Filament\Resources\MyPayslips\MyPayslipResource;
use Filament\Resources\Pages\ListRecords;

class ListMyPayslips extends ListRecords
{
    protected static string $resource = MyPayslipResource::class;
}
