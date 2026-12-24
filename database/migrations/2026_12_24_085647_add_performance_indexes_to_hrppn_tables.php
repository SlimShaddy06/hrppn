<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employments', function (Blueprint $table): void {
            $table->index(['employee_id', 'is_archived'], 'employments_emp_arch_idx');
            $table->index(['supervisor_employment_id', 'is_archived'], 'employments_sup_arch_idx');
            $table->index(['acting_supervisor_employment_id', 'is_archived'], 'employments_act_sup_arch_idx');
        });

        Schema::table('leave_applications', function (Blueprint $table): void {
            $table->index(['branch_id', 'applied_at'], 'leave_apps_branch_applied_idx');
            $table->index(['employment_id', 'start_date'], 'leave_apps_emp_start_idx');
        });

        Schema::table('claims', function (Blueprint $table): void {
            $table->index(['branch_id', 'status'], 'claims_branch_status_idx');
            $table->index(['employment_id', 'status'], 'claims_emp_status_idx');
        });

        Schema::table('overtime_requests', function (Blueprint $table): void {
            $table->index(['branch_id', 'status'], 'overtime_branch_status_idx');
        });

        Schema::table('tp1_declarations', function (Blueprint $table): void {
            $table->index(['branch_id', 'status'], 'tp1_branch_status_idx');
        });

        Schema::table('branch_transfers', function (Blueprint $table): void {
            $table->index(['from_branch_id', 'status'], 'transfers_from_branch_status_idx');
            $table->index(['effective_date'], 'transfers_effective_date_idx');
        });

        Schema::table('employee_documents', function (Blueprint $table): void {
            $table->index(['branch_id', 'expires_at'], 'emp_docs_branch_expires_idx');
        });

        Schema::table('payroll_items', function (Blueprint $table): void {
            $table->index(['employee_id', 'payroll_run_id'], 'payroll_items_emp_run_idx');
        });

        Schema::table('activity_log', function (Blueprint $table): void {
            $table->index(['log_name', 'created_at'], 'activity_log_name_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table): void {
            $table->dropIndex('activity_log_name_created_idx');
        });

        Schema::table('payroll_items', function (Blueprint $table): void {
            $table->dropIndex('payroll_items_emp_run_idx');
        });

        Schema::table('employee_documents', function (Blueprint $table): void {
            $table->dropIndex('emp_docs_branch_expires_idx');
        });

        Schema::table('branch_transfers', function (Blueprint $table): void {
            $table->dropIndex('transfers_effective_date_idx');
            $table->dropIndex('transfers_from_branch_status_idx');
        });

        Schema::table('tp1_declarations', function (Blueprint $table): void {
            $table->dropIndex('tp1_branch_status_idx');
        });

        Schema::table('overtime_requests', function (Blueprint $table): void {
            $table->dropIndex('overtime_branch_status_idx');
        });

        Schema::table('claims', function (Blueprint $table): void {
            $table->dropIndex('claims_emp_status_idx');
            $table->dropIndex('claims_branch_status_idx');
        });

        Schema::table('leave_applications', function (Blueprint $table): void {
            $table->dropIndex('leave_apps_emp_start_idx');
            $table->dropIndex('leave_apps_branch_applied_idx');
        });

        Schema::table('employments', function (Blueprint $table): void {
            $table->dropIndex('employments_act_sup_arch_idx');
            $table->dropIndex('employments_sup_arch_idx');
            $table->dropIndex('employments_emp_arch_idx');
        });
    }
};
