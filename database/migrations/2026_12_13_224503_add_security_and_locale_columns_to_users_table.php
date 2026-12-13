<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('locale', 10)->default('ms')->after('password');
            $table->boolean('is_active')->default(true)->after('locale')->index();
            $table->text('app_authentication_secret')->nullable()->after('is_active');
            $table->text('app_authentication_recovery_codes')->nullable()->after('app_authentication_secret');
            $table->timestamp('last_login_at')->nullable()->after('app_authentication_recovery_codes');
            $table->timestamp('last_activity_at')->nullable()->after('last_login_at');
            $table->timestamp('password_changed_at')->nullable()->after('last_activity_at');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropSoftDeletes();
            $table->dropColumn([
                'locale',
                'is_active',
                'app_authentication_secret',
                'app_authentication_recovery_codes',
                'last_login_at',
                'last_activity_at',
                'password_changed_at',
            ]);
        });
    }
};
