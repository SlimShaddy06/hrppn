<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_equipments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('employment_id')->constrained('employments')->cascadeOnDelete();
            $table->string('asset_code', 60)->nullable();
            $table->string('name');
            $table->string('category', 30)->default('other');
            $table->string('brand_model')->nullable();
            $table->string('serial_no', 120)->nullable();
            $table->date('assigned_at');
            $table->date('returned_at')->nullable();
            $table->string('condition_on_issue', 30)->default('good');
            $table->string('condition_on_return', 30)->nullable();
            $table->string('status', 30)->default('assigned')->index();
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
        Schema::dropIfExists('employee_equipments');
    }
};
