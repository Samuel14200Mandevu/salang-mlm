<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pharmacy_cash_entries', function (Blueprint $table) {
            $table->foreignId('sale_id')
                ->nullable()
                ->after('user_id')
                ->constrained('pharmacy_sales')
                ->nullOnDelete();
        });

        Schema::table('pharmacy_sales', function (Blueprint $table) {
            // Mode d'encaissement du ticket modérateur quand payment_method = insurance
            $table->string('patient_tender', 40)->nullable()->after('payment_method');
        });
    }

    public function down(): void
    {
        Schema::table('pharmacy_cash_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sale_id');
        });

        Schema::table('pharmacy_sales', function (Blueprint $table) {
            $table->dropColumn('patient_tender');
        });
    }
};
