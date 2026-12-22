<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_entitlements', function (Blueprint $table): void {
            $table->boolean('is_assigned')->default(false)->after('pending_days')->index();
        });

        $annualTypeIds = DB::table('leave_types')
            ->where('code', 'AL')
            ->pluck('id')
            ->all();

        if ($annualTypeIds !== []) {
            DB::table('leave_entitlements')
                ->whereIn('leave_type_id', $annualTypeIds)
                ->update(['is_assigned' => true]);
        }

        // Preserve visibility for any non-AL entitlement that already has balance activity or adjustments.
        DB::table('leave_entitlements')
            ->where(function ($query): void {
                $query->where('used_days', '>', 0)
                    ->orWhere('pending_days', '>', 0)
                    ->orWhere('adjusted_days', '!=', 0)
                    ->orWhere('carried_forward_days', '>', 0);
            })
            ->update(['is_assigned' => true]);
    }

    public function down(): void
    {
        Schema::table('leave_entitlements', function (Blueprint $table): void {
            $table->dropIndex(['is_assigned']);
            $table->dropColumn('is_assigned');
        });
    }
};
