<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'pending_rank_id')) {
                    $table->unsignedBigInteger('pending_rank_id')->nullable()->after('rank_level');
                }
                if (! Schema::hasColumn('users', 'pending_rank_level')) {
                    $table->unsignedTinyInteger('pending_rank_level')->nullable()->after('pending_rank_id');
                }
                if (! Schema::hasColumn('users', 'pending_rank_period')) {
                    $table->string('pending_rank_period', 7)->nullable()->after('pending_rank_level');
                }
            });
        }

        if (Schema::hasTable('commission_periods') && ! Schema::hasColumn('commission_periods', 'commissions_calculated_at')) {
            Schema::table('commission_periods', function (Blueprint $table) {
                $table->timestamp('commissions_calculated_at')->nullable()->after('calculation_date');
            });

            DB::table('commission_periods')
                ->where(function ($query) {
                    $query->whereIn('status', ['paid', 'closed'])
                        ->orWhere(function ($inner) {
                            $inner->where('status', 'calculated')
                                ->whereNotNull('payment_date')
                                ->where('payment_date', '<', now());
                        });
                })
                ->update(['commissions_calculated_at' => now()]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                foreach (['pending_rank_period', 'pending_rank_level', 'pending_rank_id'] as $column) {
                    if (Schema::hasColumn('users', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('commission_periods') && Schema::hasColumn('commission_periods', 'commissions_calculated_at')) {
            Schema::table('commission_periods', function (Blueprint $table) {
                $table->dropColumn('commissions_calculated_at');
            });
        }
    }
};
