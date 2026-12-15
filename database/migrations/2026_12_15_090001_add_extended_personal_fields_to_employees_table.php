<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->string('first_name', 120)->nullable()->after('full_name');
            $table->string('last_name', 120)->nullable()->after('first_name');
            $table->string('old_ic_no', 40)->nullable()->after('ic_no_hash');
            $table->string('ic_color', 30)->nullable()->after('old_ic_no');
            $table->string('place_of_birth', 120)->nullable()->after('date_of_birth');
            $table->string('blood_type', 10)->nullable()->after('religion');
            $table->string('education_level', 40)->nullable()->after('blood_type');
            $table->unsignedSmallInteger('family_members_count')->nullable()->after('marital_status');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->dropColumn([
                'first_name',
                'last_name',
                'old_ic_no',
                'ic_color',
                'place_of_birth',
                'blood_type',
                'education_level',
                'family_members_count',
            ]);
        });
    }
};
