<?php

namespace App\Console\Commands;

use App\Services\OptGatewayReconciliationService;
use Illuminate\Console\Command;

class ReconcileOptGatewayPayments extends Command
{
    protected $signature = 'payments:reconcile-opt
                            {--dry-run : Scanner sans créditer / sans marquer failed}
                            {--apply : Appliquer les alignements gateway → ledger}
                            {--stale-minutes=30 : Âge mini d’un dépôt pending à interroger}
                            {--hours=72 : Fenêtre de lookback}
                            {--notify : Alerter les admins si écarts}';

    protected $description = 'Réconcilie les dépôts OPTGateway pending / anomalies ledger';

    public function handle(OptGatewayReconciliationService $service): int
    {
        $apply = (bool) $this->option('apply');
        $dryRun = (bool) $this->option('dry-run') || ! $apply;

        if ($dryRun) {
            $this->warn('MODE DRY-RUN — aucune écriture ledger. Relancer avec --apply pour corriger.');
        } else {
            $this->info('MODE APPLY — alignement ledger autorisé.');
        }

        $staleMinutes = max(1, (int) $this->option('stale-minutes'));
        $hours = max(1, (int) $this->option('hours'));

        $report = $service->run(
            apply: ! $dryRun,
            staleMinutes: $staleMinutes,
            lookbackHours: $hours,
        );

        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['Pending scannés', $report['scanned']],
                ['Settled / would_settle', $report['settled']],
                ['Failed / would_fail', $report['failed']],
                ['Skipped / waiting', $report['skipped']],
                ['Anomalies', count($report['anomalies'])],
            ]
        );

        if ($report['actions'] !== []) {
            $this->newLine();
            $this->info('Actions');
            $this->table(
                ['Référence', 'Action', 'Détail'],
                collect($report['actions'])->map(fn ($a) => [
                    $a['reference'],
                    $a['action'],
                    $a['detail'],
                ])->all()
            );
        }

        if ($report['anomalies'] !== []) {
            $this->newLine();
            $this->warn('Anomalies');
            foreach ($report['anomalies'] as $anomaly) {
                $this->line('• ['.$anomaly['code'].'] '.$anomaly['message']);
            }
        }

        if ($this->option('notify')) {
            $service->notifyAdminsIfNeeded($report);
            $this->info('Notification admin envoyée si nécessaire.');
        }

        $hardFail = collect($report['anomalies'])->contains(
            fn (array $a) => in_array($a['code'] ?? '', ['settle_failed', 'negative_balance', 'double_refund'], true)
        );

        return $hardFail ? self::FAILURE : self::SUCCESS;
    }
}
