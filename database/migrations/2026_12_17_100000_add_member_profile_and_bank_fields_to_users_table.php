<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'birth_date')) {
                $table->date('birth_date')->nullable()->after('phone');
            }
            if (! Schema::hasColumn('users', 'gender')) {
                $table->string('gender', 20)->nullable()->after('birth_date');
            }
            if (! Schema::hasColumn('users', 'profession')) {
                $table->string('profession')->nullable()->after('gender');
            }
            if (! Schema::hasColumn('users', 'identity_number')) {
                $table->string('identity_number', 100)->nullable()->after('profession');
            }
            if (! Schema::hasColumn('users', 'bank_name')) {
                $table->string('bank_name', 100)->nullable()->after('identity_number');
            }
            if (! Schema::hasColumn('users', 'account_number')) {
                $table->string('account_number', 100)->nullable()->after('bank_name');
            }
            if (! Schema::hasColumn('users', 'account_holder')) {
                $table->string('account_holder')->nullable()->after('account_number');
            }
            if (! Schema::hasColumn('users', 'mobile_money')) {
                $table->string('mobile_money', 50)->nullable()->after('account_holder');
            }
            if (! Schema::hasColumn('users', 'signature_name')) {
                $table->string('signature_name')->nullable()->after('mobile_money');
            }
            if (! Schema::hasColumn('users', 'signature_date')) {
                $table->date('signature_date')->nullable()->after('signature_name');
            }
            if (! Schema::hasColumn('users', 'signature_location')) {
                $table->string('signature_location')->nullable()->after('signature_date');
            }
            if (! Schema::hasColumn('users', 'registered_by')) {
                $table->unsignedBigInteger('registered_by')->nullable()->after('signature_location');
            }
            if (! Schema::hasColumn('users', 'registered_at')) {
                $table->timestamp('registered_at')->nullable()->after('registered_by');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $columns = [
            'birth_date',
            'gender',
            'profession',
            'identity_number',
            'bank_name',
            'account_number',
            'account_holder',
            'mobile_money',
            'signature_name',
            'signature_date',
            'signature_location',
            'registered_by',
            'registered_at',
        ];

        Schema::table('users', function (Blueprint $table) use ($columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
