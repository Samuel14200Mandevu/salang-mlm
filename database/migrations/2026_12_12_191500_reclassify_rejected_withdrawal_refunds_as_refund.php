<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Les recrédits après rejet / échec de retrait ne sont pas des dépôts.
     */
    public function up(): void
    {
        DB::table('transactions')
            ->where('type', 'deposit')
            ->where(function ($query) {
                $query->where('description', 'like', 'Remboursement pour retrait%')
                    ->orWhere('description', 'like', 'Remboursement pour retrait rejeté%');
            })
            ->update(['type' => 'refund']);
    }

    public function down(): void
    {
        DB::table('transactions')
            ->where('type', 'refund')
            ->where('description', 'like', 'Remboursement pour retrait%')
            ->update(['type' => 'deposit']);
    }
};
