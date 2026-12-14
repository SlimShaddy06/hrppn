<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claim_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name_ms');
            $table->string('name_en');
            $table->boolean('is_mileage')->default(false);
            $table->json('mileage_tiers')->nullable();
            $table->unsignedBigInteger('annual_limit_sen')->default(0);
            $table->boolean('requires_receipt')->default(true);
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['branch_id', 'code']);
        });

        Schema::create('claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('claim_no', 50);
            $table->string('title');
            $table->unsignedTinyInteger('claim_month');
            $table->unsignedSmallInteger('claim_year');
            $table->unsignedBigInteger('total_amount_sen')->default(0);
            $table->boolean('pay_with_payroll')->default(true);
            $table->foreignId('payroll_run_id')->nullable()->constrained('payroll_runs')->nullOnDelete();
            $table->string('status', 30)->default('pending')->index();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('decision_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['branch_id', 'claim_no']);
            $table->index(['branch_id', 'claim_year', 'claim_month', 'status']);
        });

        Schema::create('claim_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('claim_id')->constrained('claims')->cascadeOnDelete();
            $table->foreignId('claim_type_id')->constrained('claim_types')->restrictOnDelete();
            $table->date('expense_date');
            $table->string('description');
            $table->decimal('distance_km', 8, 2)->nullable();
            $table->unsignedBigInteger('amount_sen')->default(0);
            $table->string('receipt_path')->nullable();
            $table->string('receipt_disk', 30)->default('private');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_items');
        Schema::dropIfExists('claims');
        Schema::dropIfExists('claim_types');
    }
};
