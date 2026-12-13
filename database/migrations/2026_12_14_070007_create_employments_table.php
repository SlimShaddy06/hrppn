<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('staff_no', 40);
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->foreignId('position_id')->nullable()->constrained('positions')->nullOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->foreignId('employment_type_id')->constrained('employment_types')->restrictOnDelete();
            $table->foreignId('supervisor_employment_id')->nullable()->constrained('employments')->nullOnDelete();

            $table->date('joined_at');
            $table->date('probation_ends_at')->nullable();
            $table->date('confirmed_at')->nullable();
            $table->date('contract_ends_at')->nullable();
            $table->date('retirement_date')->nullable();

            $table->unsignedBigInteger('current_basic_salary_sen')->default(0);
            $table->string('status', 30)->default('active')->index();
            $table->boolean('is_archived')->default(false)->index();

            $table->date('terminated_at')->nullable();
            $table->string('termination_reason', 40)->nullable();
            $table->text('termination_notes')->nullable();
            $table->json('offboarding_checklist')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['branch_id', 'staff_no']);
            $table->index(['branch_id', 'status', 'is_archived']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employments');
    }
};
