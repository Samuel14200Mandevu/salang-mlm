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

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE products MODIFY stock DECIMAL(10,2) NOT NULL DEFAULT 0');
            if (Schema::hasTable('stock_movements')) {
                DB::statement('ALTER TABLE stock_movements MODIFY quantity_delta DECIMAL(10,2) NOT NULL');
                DB::statement('ALTER TABLE stock_movements MODIFY quantity_before DECIMAL(10,2) NOT NULL');
                DB::statement('ALTER TABLE stock_movements MODIFY quantity_after DECIMAL(10,2) NOT NULL');
            }

            return;
        }

        // SQLite : change() recrée la table (Laravel 11+).
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('stock', 10, 2)->default(0)->change();
        });

        if (Schema::hasTable('stock_movements')) {
            Schema::table('stock_movements', function (Blueprint $table) {
                $table->decimal('quantity_delta', 10, 2)->change();
                $table->decimal('quantity_before', 10, 2)->change();
                $table->decimal('quantity_after', 10, 2)->change();
            });
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE products MODIFY stock INT NOT NULL DEFAULT 0');
            if (Schema::hasTable('stock_movements')) {
                DB::statement('ALTER TABLE stock_movements MODIFY quantity_delta INT NOT NULL');
                DB::statement('ALTER TABLE stock_movements MODIFY quantity_before INT UNSIGNED NOT NULL');
                DB::statement('ALTER TABLE stock_movements MODIFY quantity_after INT UNSIGNED NOT NULL');
            }

            return;
        }

        Schema::table('products', function (Blueprint $table) {
            $table->integer('stock')->default(0)->change();
        });

        if (Schema::hasTable('stock_movements')) {
            Schema::table('stock_movements', function (Blueprint $table) {
                $table->integer('quantity_delta')->change();
                $table->unsignedInteger('quantity_before')->change();
                $table->unsignedInteger('quantity_after')->change();
            });
        }
    }
};
