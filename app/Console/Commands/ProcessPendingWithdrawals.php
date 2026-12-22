<?php

namespace App\Console\Commands;

use App\Models\Withdrawal;
use Illuminate\Console\Command;

class ProcessPendingWithdrawals extends Command
{
    protected $signature = 'withdrawals:process
                            {--id= : ID du retrait spécifique}
                            {--dry-run : Simulation sans modifications}
                            {--force : Conservé pour compatibilité, sans effet de paiement}';

    protected $description = 'Lister les retraits réservés (aucun paiement automatique)';

    public function handle(): int
    {
        $query = Withdrawal::query()->whereIn('status', Withdrawal::reservedStatuses());

        if ($this->option('id')) {
            $query->whereKey($this->option('id'));
        }

        $withdrawals = $query->orderBy('id')->get(['id', 'amount', 'method', 'status', 'user_id']);

        $this->warn('Aucun retrait n’est payé automatiquement. Autorisez puis confirmez la référence de transfert.');
        $this->info('Retraits encore réservés : '.$withdrawals->count());

        foreach ($withdrawals as $withdrawal) {
            $this->line(sprintf(
                '  #%d  $%s  %s  %s',
                $withdrawal->id,
                number_format((float) $withdrawal->amount, 2),
                $withdrawal->method,
                $withdrawal->status
            ));
        }

        return self::SUCCESS;
    }
}
