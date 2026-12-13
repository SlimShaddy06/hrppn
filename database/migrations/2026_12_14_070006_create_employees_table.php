<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('full_name');
            $table->text('ic_no')->nullable();
            $table->string('ic_no_hash', 64)->nullable()->unique();
            $table->text('passport_no')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('race', 50)->nullable();
            $table->string('religion', 50)->nullable();
            $table->string('marital_status', 30)->nullable();
            $table->string('nationality', 60)->default('Malaysia');
            $table->text('permanent_address')->nullable();
            $table->text('correspondence_address')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('personal_email')->nullable();
            $table->string('photo_path')->nullable();

            // Statutory & Bank (text-only optional bank fields; sensitive encrypted)
            $table->string('epf_no', 50)->nullable();
            $table->string('socso_no', 50)->nullable();
            $table->text('income_tax_no')->nullable();
            $table->string('pcb_category', 40)->nullable();
            $table->boolean('has_zakat')->default(false);
            $table->unsignedInteger('zakat_amount_sen')->default(0);
            $table->decimal('epf_employee_rate', 5, 2)->nullable();
            $table->string('bank_name', 100)->nullable();
            $table->text('bank_account_no')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
