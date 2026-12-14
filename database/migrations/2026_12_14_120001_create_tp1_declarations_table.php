<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tp1_declarations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('medical_parents_sen')->default(0);
            $table->unsignedBigInteger('disabled_equipment_sen')->default(0);
            $table->unsignedBigInteger('education_fees_sen')->default(0);
            $table->unsignedBigInteger('lifestyle_sen')->default(0);
            $table->unsignedBigInteger('life_insurance_sen')->default(0);
            $table->unsignedBigInteger('medical_insurance_sen')->default(0);
            $table->unsignedBigInteger('sspn_sen')->default(0);
            $table->unsignedBigInteger('other_relief_sen')->default(0);
            $table->unsignedBigInteger('total_relief_sen')->default(0);
            $table->text('notes')->nullable();
            $table->string('status', 30)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('decision_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['employment_id', 'year']);
            $table->index(['branch_id', 'year', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tp1_declarations');
    }
};
