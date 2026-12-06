<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pharmacy_sales')) {
            return;
        }

        Schema::table('pharmacy_sales', function (Blueprint $table) {
            if (! Schema::hasColumn('pharmacy_sales', 'status')) {
                $table->string('status', 32)->default('completed')->after('ticket_number');
                $table->index('status');
            }
            if (! Schema::hasColumn('pharmacy_sales', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pharmacy_sales')) {
            return;
        }

        Schema::table('pharmacy_sales', function (Blueprint $table) {
            $cols = array_values(array_filter([
                Schema::hasColumn('pharmacy_sales', 'cancelled_at') ? 'cancelled_at' : null,
                Schema::hasColumn('pharmacy_sales', 'status') ? 'status' : null,
            ]));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
