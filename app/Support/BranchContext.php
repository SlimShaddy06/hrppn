<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Branch;
use Closure;
use Filament\Facades\Filament;

class BranchContext
{
    protected ?int $branchId = null;

    protected bool $bypassTenancy = false;

    public function setBranch(?Branch $branch): void
    {
        $this->branchId = $branch?->getKey();
    }

    public function setBranchId(?int $branchId): void
    {
        $this->branchId = $branchId;
    }

    public function id(): ?int
    {
        if ($this->bypassTenancy) {
            return null;
        }

        if ($this->branchId !== null) {
            return $this->branchId;
        }

        $tenant = Filament::getTenant();

        return $tenant?->getKey();
    }

    public function branch(): ?Branch
    {
        $id = $this->id();

        if ($id === null) {
            return null;
        }

        return Branch::query()->find($id);
    }

    public function isBypassed(): bool
    {
        return $this->bypassTenancy;
    }

    public function clear(): void
    {
        $this->branchId = null;
        $this->bypassTenancy = false;
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function withoutTenancy(Closure $callback): mixed
    {
        $previous = $this->bypassTenancy;
        $this->bypassTenancy = true;

        try {
            return $callback();
        } finally {
            $this->bypassTenancy = $previous;
        }
    }
}
