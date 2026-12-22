<?php

use App\Services\PvManagementService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pv_history') || ! Schema::hasTable('user_pv_balances')) {
            return;
        }

        $result = app(PvManagementService::class)->reclassifyOpenPeriodAdhesionPv();

        Log::info('Reclassement PV adhésion période ouverte', $result);
    }

    public function down(): void
    {
        // Irréversible : les PV d'adhésion restent dans available_pv jusqu'à la clôture.
    }
};
