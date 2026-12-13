<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employment_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name_ms');
            $table->string('name_en');
            $table->boolean('is_epf_eligible')->default(true);
            $table->boolean('is_socso_eligible')->default(true);
            $table->boolean('is_eis_eligible')->default(true);
            $table->boolean('is_leave_eligible')->default(true);
            $table->boolean('is_allowance_eligible')->default(true);
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employment_types');
    }
};
