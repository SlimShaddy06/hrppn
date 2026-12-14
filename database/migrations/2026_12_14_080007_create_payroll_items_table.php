<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();

            // Locked snapshot display fields
            $table->string('staff_no', 40);
            $table->string('employee_name');
            $table->string('ic_no_masked', 40)->nullable();
            $table->string('department_name')->nullable();
            $table->string('position_name')->nullable();
            $table->string('epf_no', 50)->nullable();
            $table->string('socso_no', 50)->nullable();
            $table->string('income_tax_no', 60)->nullable();
            $table->string('bank_name', 100)->nullable();
            $table->string('bank_account_no_masked', 60)->nullable();

            // Monetary fields in sen
            $table->unsignedBigInteger('basic_salary_sen')->default(0);
            $table->unsignedBigInteger('total_allowances_sen')->default(0);
            $table->unsignedBigInteger('gross_salary_sen')->default(0);

            $table->unsignedBigInteger('epf_employee_sen')->default(0);
            $table->unsignedBigInteger('epf_employer_sen')->default(0);
            $table->unsignedBigInteger('socso_employee_sen')->default(0);
            $table->unsignedBigInteger('socso_employer_sen')->default(0);
            $table->unsignedBigInteger('eis_employee_sen')->default(0);
            $table->unsignedBigInteger('eis_employer_sen')->default(0);
            $table->unsignedBigInteger('pcb_sen')->default(0);
            $table->unsignedBigInteger('zakat_sen')->default(0);
            $table->unsignedBigInteger('other_deductions_sen')->default(0);

            $table->unsignedBigInteger('total_deductions_sen')->default(0);
            $table->unsignedBigInteger('net_salary_sen')->default(0);
            $table->unsignedBigInteger('total_employer_cost_sen')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['payroll_run_id', 'employment_id']);
            $table->index(['branch_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_items');
    }
};
