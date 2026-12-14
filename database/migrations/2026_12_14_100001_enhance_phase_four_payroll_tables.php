<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->string('run_type', 30)->default('regular')->after('month')->index();
            $table->string('batch_id')->nullable()->after('notes');
            $table->foreignId('computed_by')->nullable()->after('computed_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->dropUnique(['branch_id', 'year', 'month']);
            $table->index(['branch_id', 'year', 'month', 'run_type'], 'payroll_runs_branch_period_type_idx');
        });

        Schema::table('payroll_items', function (Blueprint $table): void {
            $table->decimal('prorate_ratio', 6, 4)->default(1.0000)->after('basic_salary_sen');
            $table->unsignedBigInteger('overtime_sen')->default(0)->after('total_allowances_sen');
            $table->boolean('has_minimum_wage_warning')->default(false)->after('total_employer_cost_sen');
            $table->unsignedBigInteger('minimum_wage_sen')->default(0)->after('has_minimum_wage_warning');
        });

        Schema::table('employee_deductions', function (Blueprint $table): void {
            $table->boolean('is_loan')->default(false)->after('amount_sen');
            $table->unsignedBigInteger('total_loan_sen')->default(0)->after('is_loan');
            $table->unsignedBigInteger('remaining_balance_sen')->default(0)->after('total_loan_sen');
            $table->timestamp('loan_settled_at')->nullable()->after('remaining_balance_sen');
        });
    }

    public function down(): void
    {
        Schema::table('employee_deductions', function (Blueprint $table): void {
            $table->dropColumn(['is_loan', 'total_loan_sen', 'remaining_balance_sen', 'loan_settled_at']);
        });

        Schema::table('payroll_items', function (Blueprint $table): void {
            $table->dropColumn(['prorate_ratio', 'overtime_sen', 'has_minimum_wage_warning', 'minimum_wage_sen']);
        });

        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->dropIndex('payroll_runs_branch_period_type_idx');
            $table->unique(['branch_id', 'year', 'month']);
        });

        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('computed_by');
            $table->dropColumn(['run_type', 'batch_id']);
        });
    }
};
