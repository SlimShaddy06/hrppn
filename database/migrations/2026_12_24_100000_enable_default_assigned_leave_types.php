<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $unpaidTypeIds = DB::table('leave_types')
            ->where('is_paid', false)
            ->pluck('id')
            ->all();

        DB::table('leave_entitlements')
            ->where(function ($query) use ($unpaidTypeIds): void {
                $query->where('entitled_days', '>', 0);

                if ($unpaidTypeIds !== []) {
                    $query->orWhereIn('leave_type_id', $unpaidTypeIds);
                }
            })
            ->update(['is_assigned' => true]);
    }

    public function down(): void
    {
        // Intentional no-op to preserve admin-assigned leave visibility toggles.
    }
};
