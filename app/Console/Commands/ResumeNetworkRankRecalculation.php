<?php

namespace App\Console\Commands;

use App\Services\MLM\NetworkRankRecalculationService;
use Illuminate\Console\Command;

class ResumeNetworkRankRecalculation extends Command
{
    protected $signature = 'mlm:resume-network-rank-recalc';

    protected $description = 'Relance le recalcul des grades réseau s’il s’est interrompu après un import PV';

    public function handle(NetworkRankRecalculationService $service): int
    {
        $service->resumeIfStale();

        return self::SUCCESS;
    }
}
