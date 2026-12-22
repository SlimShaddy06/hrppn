<?php

declare(strict_types=1);

namespace App\Filament\Resources\MyLeaves\Pages;

use App\Filament\Resources\MyLeaves\MyLeaveResource;
use App\Services\Leave\LeaveEntitlementService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\View\View;

class ListMyLeaves extends ListRecords
{
    protected static string $resource = MyLeaveResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('hrppn.resources.my_leave.apply_action')),
        ];
    }

    public function getHeader(): ?View
    {
        $employment = MyLeaveResource::resolveActiveEmployment();
        $year = (int) now()->year;
        $entitlements = $employment !== null
            ? app(LeaveEntitlementService::class)->getVisibleEntitlementsForApplication($employment, $year)
            : collect();

        return view('filament.resources.my-leaves.header', [
            'heading' => $this->getHeading(),
            'actions' => $this->getCachedHeaderActions(),
            'entitlements' => $entitlements,
            'year' => $year,
        ]);
    }
}
