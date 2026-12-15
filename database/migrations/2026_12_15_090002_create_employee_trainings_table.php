<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_trainings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->string('title');
            $table->string('provider')->nullable();
            $table->string('certificate_no', 80)->nullable();
            $table->string('training_type', 30)->default('external');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->decimal('duration_hours', 6, 2)->nullable();
            $table->unsignedBigInteger('cost_sen')->default(0);
            $table->string('status', 30)->default('completed')->index();
            $table->date('expires_at')->nullable()->index();
            $table->string('certificate_path')->nullable();
            $table->string('certificate_disk', 30)->default('private');
            $table->string('original_filename')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'employment_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_trainings');
    }
};
