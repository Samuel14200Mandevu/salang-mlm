<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (! Schema::hasColumn('orders', 'cancelled_at')) {
                    $table->timestamp('cancelled_at')->nullable()->after('paid_at');
                }
                if (! Schema::hasColumn('orders', 'cancelled_by')) {
                    $table->unsignedBigInteger('cancelled_by')->nullable()->after('cancelled_at');
                }
            });
        }

        if (Schema::hasTable('commissions')) {
            Schema::table('commissions', function (Blueprint $table) {
                if (! Schema::hasColumn('commissions', 'cancelled_at')) {
                    $table->timestamp('cancelled_at')->nullable()->after('paid_at');
                }
                if (! Schema::hasColumn('commissions', 'cancelled_by')) {
                    $table->unsignedBigInteger('cancelled_by')->nullable()->after('cancelled_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    Schema::hasColumn('orders', 'cancelled_by') ? 'cancelled_by' : null,
                    Schema::hasColumn('orders', 'cancelled_at') ? 'cancelled_at' : null,
                ]));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('commissions')) {
            Schema::table('commissions', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    Schema::hasColumn('commissions', 'cancelled_by') ? 'cancelled_by' : null,
                    Schema::hasColumn('commissions', 'cancelled_at') ? 'cancelled_at' : null,
                ]));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
