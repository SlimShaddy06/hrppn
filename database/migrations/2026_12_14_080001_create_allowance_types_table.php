<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('allowance_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name_ms');
            $table->string('name_en');
            $table->string('calculation_type', 30)->default('fixed');
            $table->unsignedBigInteger('default_amount_sen')->default(0);
            $table->unsignedInteger('default_percent_bps')->default(0);
            $table->boolean('is_recurring')->default(true);
            $table->boolean('is_epf_applicable')->default(true);
            $table->boolean('is_socso_applicable')->default(true);
            $table->boolean('is_eis_applicable')->default(true);
            $table->boolean('is_pcb_applicable')->default(true);
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['branch_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('allowance_types');
    }
};
