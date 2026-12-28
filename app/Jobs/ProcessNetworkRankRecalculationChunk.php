<?php

namespace App\Jobs;

use App\Services\MLM\NetworkRankRecalculationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessNetworkRankRecalculationChunk implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 80;

    public int $tries = 3;

    public function handle(NetworkRankRecalculationService $service): void
    {
        $service->processChunk();
    }
}
