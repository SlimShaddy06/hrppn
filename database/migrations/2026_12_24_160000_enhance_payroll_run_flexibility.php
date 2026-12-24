<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->boolean('include_overtime')->default(true)->after('run_type');
            $table->boolean('include_claims')->default(true)->after('include_overtime');
            $table->boolean('include_unpaid_leave')->default(true)->after('include_claims');
            $table->boolean('include_recurring_deductions')->default(true)->after('include_unpaid_leave');
            $table->string('prorate_method_override', 30)->nullable()->after('include_recurring_deductions');
            $table->json('selected_department_ids')->nullable()->after('prorate_method_override');
            $table->json('excluded_employment_ids')->nullable()->after('selected_department_ids');
            $table->text('unlock_reason')->nullable()->after('locked_at');
            $table->timestamp('unlocked_at')->nullable()->after('unlock_reason');
            $table->foreignId('unlocked_by')->nullable()->after('unlocked_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('payroll_item_lines', function (Blueprint $table): void {
            $table->foreignId('employee_deduction_id')
                ->nullable()
                ->after('payroll_item_id')
                ->constrained('employee_deductions')
                ->nullOnDelete();
        });

        Schema::create('payroll_run_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->boolean('is_excluded')->default(false);
            $table->unsignedBigInteger('override_basic_salary_sen')->nullable();
            $table->decimal('override_unpaid_leave_days', 5, 2)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['payroll_run_id', 'employment_id'], 'pr_overrides_run_emp_unique');
        });

        Schema::create('payroll_run_loan_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('employee_deduction_id')->constrained('employee_deductions')->cascadeOnDelete();
            $table->string('action', 20)->default('normal'); // normal | skip | override | settle
            $table->unsignedBigInteger('override_amount_sen')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['payroll_run_id', 'employee_deduction_id'], 'pr_loan_overrides_run_ded_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_run_loan_overrides');
        Schema::dropIfExists('payroll_run_overrides');

        Schema::table('payroll_item_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('employee_deduction_id');
        });

        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('unlocked_by');
            $table->dropColumn([
                'include_overtime',
                'include_claims',
                'include_unpaid_leave',
                'include_recurring_deductions',
                'prorate_method_override',
                'selected_department_ids',
                'excluded_employment_ids',
                'unlock_reason',
                'unlocked_at',
            ]);
        });
    }
};
