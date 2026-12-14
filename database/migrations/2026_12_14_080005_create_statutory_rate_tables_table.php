<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('statutory_rate_tables', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->index();
            $table->string('name');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('statutory_rate_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('statutory_rate_table_id')->constrained('statutory_rate_tables')->cascadeOnDelete();
            $table->string('category', 30)->default('standard')->index();
            $table->unsignedBigInteger('min_salary_sen')->default(0);
            $table->unsignedBigInteger('max_salary_sen')->nullable();
            $table->unsignedInteger('employee_rate_bps')->nullable();
            $table->unsignedInteger('employer_rate_bps')->nullable();
            $table->unsignedBigInteger('employee_fixed_sen')->nullable();
            $table->unsignedBigInteger('employer_fixed_sen')->nullable();
            $table->timestamps();

            $table->index(['statutory_rate_table_id', 'category', 'min_salary_sen'], 'stat_rows_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('statutory_rate_rows');
        Schema::dropIfExists('statutory_rate_tables');
    }
};
