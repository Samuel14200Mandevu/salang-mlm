<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if (Schema::hasTable('pharmacy_sale_items') && Schema::hasColumn('pharmacy_sale_items', 'quantity')) {
            if ($driver === 'mysql') {
                DB::statement('ALTER TABLE pharmacy_sale_items MODIFY quantity DECIMAL(10,2) NOT NULL');
            } else {
                Schema::table('pharmacy_sale_items', function (Blueprint $table) {
                    $table->decimal('quantity', 10, 2)->default(1)->change();
                });
            }
        }

        if (Schema::hasTable('pharmacy_patients') && ! Schema::hasColumn('pharmacy_patients', 'phone_normalized')) {
            Schema::table('pharmacy_patients', function (Blueprint $table) {
                $table->string('phone_normalized', 32)->nullable()->after('phone');
                $table->unique('phone_normalized');
            });

            // Backfill best-effort (digits only).
            $patients = DB::table('pharmacy_patients')->whereNotNull('phone')->get(['id', 'phone']);
            foreach ($patients as $patient) {
                $digits = preg_replace('/\D+/', '', (string) $patient->phone) ?: null;
                if ($digits === null || $digits === '') {
                    continue;
                }
                try {
                    DB::table('pharmacy_patients')->where('id', $patient->id)->update([
                        'phone_normalized' => $digits,
                    ]);
                } catch (\Throwable) {
                    // Conflits d’unicité éventuels : laisser null, à résoudre manuellement.
                }
            }
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if (Schema::hasTable('pharmacy_patients') && Schema::hasColumn('pharmacy_patients', 'phone_normalized')) {
            Schema::table('pharmacy_patients', function (Blueprint $table) {
                $table->dropUnique(['phone_normalized']);
                $table->dropColumn('phone_normalized');
            });
        }

        if (Schema::hasTable('pharmacy_sale_items') && Schema::hasColumn('pharmacy_sale_items', 'quantity')) {
            if ($driver === 'mysql') {
                DB::statement('ALTER TABLE pharmacy_sale_items MODIFY quantity INT UNSIGNED NOT NULL');
            } else {
                Schema::table('pharmacy_sale_items', function (Blueprint $table) {
                    $table->unsignedInteger('quantity')->default(1)->change();
                });
            }
        }
    }
};
