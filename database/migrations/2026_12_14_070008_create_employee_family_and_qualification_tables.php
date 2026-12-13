<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_spouses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('name');
            $table->text('ic_no')->nullable();
            $table->boolean('is_working')->default(false);
            $table->string('employer_name')->nullable();
            $table->string('phone', 50)->nullable();
            $table->timestamps();
        });

        Schema::create('employee_children', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('name');
            $table->text('ic_or_birth_cert_no')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->boolean('is_studying_tertiary')->default(false);
            $table->boolean('is_disabled')->default(false);
            $table->timestamps();
        });

        Schema::create('employee_emergency_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('name');
            $table->string('relationship', 60);
            $table->string('phone', 50);
            $table->text('address')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::create('employee_educations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('level', 60);
            $table->string('institution');
            $table->string('field_of_study')->nullable();
            $table->unsignedSmallInteger('year_completed')->nullable();
            $table->string('grade_or_cgpa', 40)->nullable();
            $table->string('certificate_name')->nullable();
            $table->timestamps();
        });

        Schema::create('employee_experiences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('employer_name');
            $table->string('position_title');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->text('responsibilities')->nullable();
            $table->timestamps();
        });

        Schema::create('employee_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('category', 40)->default('other')->index();
            $table->string('title');
            $table->string('disk', 30)->default('private');
            $table->string('file_path');
            $table->string('original_filename');
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->date('expires_at')->nullable()->index();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_documents');
        Schema::dropIfExists('employee_experiences');
        Schema::dropIfExists('employee_educations');
        Schema::dropIfExists('employee_emergency_contacts');
        Schema::dropIfExists('employee_children');
        Schema::dropIfExists('employee_spouses');
    }
};
