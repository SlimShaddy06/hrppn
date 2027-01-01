<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_items', function (Blueprint $table): void {
            $table->boolean('is_reviewed')->default(false)->after('minimum_wage_sen')->index();
            $table->foreignId('reviewed_by')->nullable()->after('is_reviewed')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->text('review_note')->nullable()->after('reviewed_at');
            $table->string('review_hash', 64)->nullable()->after('review_note');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn([
                'is_reviewed',
                'reviewed_at',
                'review_note',
                'review_hash',
            ]);
        });
    }
};
