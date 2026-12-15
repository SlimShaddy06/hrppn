<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_disciplinary_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->string('case_no', 60)->nullable();
            $table->date('incident_date');
            $table->date('reported_date')->nullable();
            $table->string('category', 40)->default('conduct');
            $table->string('action_type', 40)->default('verbal_warning');
            $table->string('severity', 30)->default('minor');
            $table->string('title');
            $table->text('description')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->string('status', 30)->default('open')->index();
            $table->date('resolved_at')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_disk', 30)->default('private');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'employment_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_disciplinary_records');
    }
};
