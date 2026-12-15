<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employment_policy_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('employment_id')->unique()->constrained('employments')->cascadeOnDelete();

            // Leave Policy Overrides
            $table->decimal('annual_leave_override_days', 5, 1)->nullable();
            $table->decimal('carry_forward_max_days', 5, 1)->nullable();
            $table->boolean('leave_prorate_override')->nullable();
            $table->text('leave_notes')->nullable();

            // Claim Policy Settings
            $table->boolean('claim_eligible')->default(true);
            $table->boolean('mileage_claim_eligible')->default(true);
            $table->unsignedBigInteger('monthly_claim_limit_sen')->nullable();
            $table->unsignedBigInteger('annual_claim_limit_sen')->nullable();
            $table->text('claim_notes')->nullable();

            // Timeoff / Work Schedule Policy
            $table->string('work_schedule_type', 30)->default('standard');
            $table->string('work_start_time', 10)->default('08:00');
            $table->string('work_end_time', 10)->default('17:00');
            $table->unsignedSmallInteger('break_minutes')->default(60);
            $table->unsignedSmallInteger('grace_late_minutes')->default(15);
            $table->boolean('overtime_eligible')->default(true);
            $table->boolean('timeoff_in_lieu_eligible')->default(false);
            $table->boolean('geofence_required')->default(true);
            $table->text('timeoff_notes')->nullable();

            // App / Portal Preferences
            $table->boolean('allow_mobile_checkin')->default(true);
            $table->boolean('allow_ess_profile_update')->default(true);
            $table->boolean('notify_payslip_email')->default(true);
            $table->boolean('notify_leave_email')->default(true);

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employment_policy_settings');
    }
};
