<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('overtime_requests', function (Blueprint $table): void {
            $table->string('attachment_path')->nullable()->after('reason');
            $table->string('attachment_disk', 30)->default('private')->after('attachment_path');
        });
    }

    public function down(): void
    {
        Schema::table('overtime_requests', function (Blueprint $table): void {
            $table->dropColumn(['attachment_path', 'attachment_disk']);
        });
    }
};
