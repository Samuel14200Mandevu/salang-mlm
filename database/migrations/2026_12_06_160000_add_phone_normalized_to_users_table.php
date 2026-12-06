<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || Schema::hasColumn('users', 'phone_normalized')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('phone_normalized', 32)->nullable()->after('phone');
            $table->unique('phone_normalized');
        });

        // Backfill uniquement pour les clients POS (les membres peuvent partager un téléphone).
        $users = DB::table('users')
            ->where('user_type', 'client')
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->get(['id', 'phone']);
        $seen = [];

        foreach ($users as $user) {
            $digits = preg_replace('/\D+/', '', (string) $user->phone) ?: null;
            if ($digits === null || $digits === '') {
                continue;
            }

            if (isset($seen[$digits])) {
                continue;
            }

            try {
                DB::table('users')->where('id', $user->id)->update([
                    'phone_normalized' => $digits,
                ]);
                $seen[$digits] = true;
            } catch (\Throwable) {
                // Conflits d'unicité : laisser null, à résoudre manuellement.
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'phone_normalized')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone_normalized']);
            $table->dropColumn('phone_normalized');
        });
    }
};
