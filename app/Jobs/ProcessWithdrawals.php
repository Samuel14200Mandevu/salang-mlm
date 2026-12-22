<?php

namespace App\Jobs;

use App\Models\Withdrawal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Ne paie plus automatiquement : un retrait n’est soldé qu’après confirmation
 * de transfert (référence Mobile Money) ou remise guichet.
 */
class ProcessWithdrawals implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 3600;

    public function handle(): void
    {
        $pending = Withdrawal::query()
            ->whereIn('status', Withdrawal::reservedStatuses())
            ->count();

        Log::info('ProcessWithdrawals: aucun paiement automatique', [
            'reserved_withdrawals' => $pending,
        ]);
    }
}
