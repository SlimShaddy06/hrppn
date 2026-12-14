<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->string('type', 20)->default('earning'); // earning | deduction
            $table->string('code', 30);
            $table->string('label_ms');
            $table->string('label_en');
            $table->unsignedBigInteger('amount_sen')->default(0);
            $table->boolean('is_epf_applicable')->default(true);
            $table->boolean('is_socso_applicable')->default(true);
            $table->boolean('is_eis_applicable')->default(true);
            $table->boolean('is_pcb_applicable')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['payroll_run_id', 'employment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_adjustments');
    }
};
