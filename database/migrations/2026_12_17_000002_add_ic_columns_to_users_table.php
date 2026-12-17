<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('ic_no')->nullable()->after('email');
            $table->string('ic_no_hash', 64)->nullable()->unique()->after('ic_no');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['ic_no_hash']);
            $table->dropColumn(['ic_no', 'ic_no_hash']);
        });
    }
};
