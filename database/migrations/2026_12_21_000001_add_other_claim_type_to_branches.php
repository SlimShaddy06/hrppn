<?php

declare(strict_types=1);

use App\Models\Branch;
use App\Models\ClaimType;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        foreach (Branch::query()->get() as $branch) {
            ClaimType::query()
                ->withoutGlobalScope('branch')
                ->firstOrCreate(
                    [
                        'branch_id' => $branch->getKey(),
                        'code' => 'OTHER',
                    ],
                    [
                        'name_ms' => 'Lain-lain',
                        'name_en' => 'Others',
                        'is_mileage' => false,
                        'annual_limit_sen' => 0,
                        'requires_receipt' => false,
                        'is_active' => true,
                    ],
                );
        }
    }

    public function down(): void
    {
        // Intentionally preserve existing claim types on rollback.
    }
};
