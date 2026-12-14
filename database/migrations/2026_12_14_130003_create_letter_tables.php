<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('letter_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name_ms');
            $table->string('name_en');
            $table->string('subject_ms');
            $table->string('subject_en');
            $table->longText('body_ms');
            $table->longText('body_en');
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['branch_id', 'code']);
        });

        Schema::create('generated_letters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('letter_template_id')->constrained('letter_templates')->restrictOnDelete();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('reference_no', 80);
            $table->string('locale', 10)->default('ms');
            $table->string('subject');
            $table->longText('body_rendered');
            $table->date('issued_date');
            $table->string('pdf_path')->nullable();
            $table->string('pdf_disk', 30)->default('private');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'reference_no']);
            $table->index(['employment_id', 'issued_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generated_letters');
        Schema::dropIfExists('letter_templates');
    }
};
