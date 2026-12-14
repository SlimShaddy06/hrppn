<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('period_label', 60);
            $table->date('pay_date');
            $table->string('status', 30)->default('draft')->index();
            $table->unsignedInteger('total_employees')->default(0);
            $table->unsignedBigInteger('total_gross_sen')->default(0);
            $table->unsignedBigInteger('total_deductions_sen')->default(0);
            $table->unsignedBigInteger('total_net_sen')->default(0);
            $table->unsignedBigInteger('total_employer_contributions_sen')->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('computed_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['branch_id', 'year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_runs');
    }
};
