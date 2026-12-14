<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employments', function (Blueprint $table): void {
            $table->foreignId('acting_supervisor_employment_id')
                ->nullable()
                ->after('supervisor_employment_id')
                ->constrained('employments')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('acting_supervisor_employment_id');
        });
    }
};
