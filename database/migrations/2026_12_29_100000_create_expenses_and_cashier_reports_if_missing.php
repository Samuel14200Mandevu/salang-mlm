<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'total_bv')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->decimal('total_bv', 15, 2)->default(0)->after('total_pv');
            });
        }

        if (! Schema::hasTable('expenses')) {
            Schema::create('expenses', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('expense_type', 20)->default('caisse');
                $table->unsignedBigInteger('related_user_id')->nullable();
                $table->string('category', 100);
                $table->string('title');
                $table->text('description')->nullable();
                $table->decimal('amount', 15, 2);
                $table->string('currency', 3)->default('USD');
                $table->date('expense_date');
                $table->string('payment_method', 20)->default('cash');
                $table->string('reference', 100)->nullable();
                $table->string('receipt_image')->nullable();
                $table->string('status', 20)->default('approved');
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->text('rejection_reason')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('related_user_id')->references('id')->on('users')->nullOnDelete();
                $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
                $table->index(['user_id', 'expense_date']);
                $table->index('status');
            });
        }

        if (! Schema::hasTable('cashier_reports')) {
            Schema::create('cashier_reports', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->date('report_date');
                $table->string('report_number', 50)->unique();
                $table->decimal('total_sales', 15, 2)->default(0);
                $table->decimal('total_sales_cdf', 15, 2)->default(0);
                $table->decimal('total_pos', 15, 2)->default(0);
                $table->decimal('total_pos_cdf', 15, 2)->default(0);
                $table->decimal('total_mlm', 15, 2)->default(0);
                $table->decimal('total_mlm_cdf', 15, 2)->default(0);
                $table->integer('total_orders')->default(0);
                $table->integer('total_pv')->default(0);
                $table->integer('total_bv')->default(0);
                $table->decimal('total_expenses', 15, 2)->default(0);
                $table->decimal('total_expenses_cdf', 15, 2)->default(0);
                $table->decimal('total_commissions', 15, 2)->default(0);
                $table->decimal('total_commissions_cdf', 15, 2)->default(0);
                $table->decimal('net_balance', 15, 2)->default(0);
                $table->decimal('net_balance_cdf', 15, 2)->default(0);
                $table->decimal('cash_amount', 15, 2)->default(0);
                $table->decimal('cash_amount_cdf', 15, 2)->default(0);
                $table->decimal('mobile_money_amount', 15, 2)->default(0);
                $table->decimal('mobile_money_amount_cdf', 15, 2)->default(0);
                $table->decimal('bank_amount', 15, 2)->default(0);
                $table->decimal('bank_amount_cdf', 15, 2)->default(0);
                $table->decimal('opening_balance', 15, 2)->default(0);
                $table->decimal('opening_balance_cdf', 15, 2)->default(0);
                $table->decimal('closing_balance', 15, 2)->default(0);
                $table->decimal('closing_balance_cdf', 15, 2)->default(0);
                $table->decimal('theoretical_balance', 15, 2)->default(0);
                $table->decimal('theoretical_balance_cdf', 15, 2)->default(0);
                $table->decimal('difference', 15, 2)->default(0);
                $table->decimal('difference_cdf', 15, 2)->default(0);
                $table->integer('new_members')->default(0);
                $table->integer('new_clients')->default(0);
                $table->string('status', 20)->default('draft');
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->text('rejection_reason')->nullable();
                $table->text('notes')->nullable();
                $table->string('signature_name')->nullable();
                $table->timestamp('signature_at')->nullable();
                $table->json('details')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
                $table->index(['user_id', 'report_date']);
                $table->index('status');
                $table->index('report_date');
            });
        }
    }

    public function down(): void
    {
        // Tables historiques déjà présentes en prod : ne pas les supprimer.
    }
};
