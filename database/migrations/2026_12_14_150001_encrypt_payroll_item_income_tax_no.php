<?php

declare(strict_types=1);

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_items', function (Blueprint $table): void {
            $table->text('income_tax_no')->nullable()->change();
        });

        DB::table('payroll_items')
            ->whereNotNull('income_tax_no')
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $value = (string) $row->income_tax_no;

                    if ($value === '') {
                        continue;
                    }

                    try {
                        Crypt::decryptString($value);
                    } catch (DecryptException) {
                        DB::table('payroll_items')
                            ->where('id', $row->id)
                            ->update([
                                'income_tax_no' => Crypt::encryptString($value),
                            ]);
                    }
                }
            });
    }

    public function down(): void
    {
        DB::table('payroll_items')
            ->whereNotNull('income_tax_no')
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $value = (string) $row->income_tax_no;

                    if ($value === '') {
                        continue;
                    }

                    try {
                        $plain = Crypt::decryptString($value);
                        DB::table('payroll_items')
                            ->where('id', $row->id)
                            ->update([
                                'income_tax_no' => mb_substr($plain, 0, 60),
                            ]);
                    } catch (DecryptException) {
                        // Already plaintext.
                    }
                }
            });

        Schema::table('payroll_items', function (Blueprint $table): void {
            $table->string('income_tax_no', 60)->nullable()->change();
        });
    }
};
