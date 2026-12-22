<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_logs', function (Blueprint $table): void {
            $table->string('clock_in_location')->nullable()->after('clock_out_lng');
            $table->string('clock_out_location')->nullable()->after('clock_in_location');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_logs', function (Blueprint $table): void {
            $table->dropColumn(['clock_in_location', 'clock_out_location']);
        });
    }
};
