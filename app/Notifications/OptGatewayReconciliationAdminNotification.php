<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OptGatewayReconciliationAdminNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array{
     *     scanned?: int,
     *     settled?: int,
     *     failed?: int,
     *     skipped?: int,
     *     anomalies?: list<array{code: string, message: string, meta?: array}>,
     *     actions?: list<array{reference: string, action: string, detail: string}>
     * }  $report
     */
    public function __construct(
        protected array $report,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $anomalies = $this->report['anomalies'] ?? [];
        $mail = (new MailMessage)
            ->subject('Réconciliation OPTGateway — Salang MLM')
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line('Rapport de réconciliation OPT ↔ portefeuille.')
            ->line('**Pending scannés :** '.((int) ($this->report['scanned'] ?? 0)))
            ->line('**Crédités / à créditer :** '.((int) ($this->report['settled'] ?? 0)))
            ->line('**Marqués failed :** '.((int) ($this->report['failed'] ?? 0)))
            ->line('**Ignorés / en attente :** '.((int) ($this->report['skipped'] ?? 0)))
            ->line('**Anomalies :** '.count($anomalies));

        foreach (array_slice($anomalies, 0, 8) as $anomaly) {
            $mail->line('• '.($anomaly['code'] ?? 'issue').' — '.($anomaly['message'] ?? ''));
        }

        if (count($anomalies) > 8) {
            $mail->line('… et '.(count($anomalies) - 8).' autre(s).');
        }

        return $mail
            ->action('Voir les portefeuilles', url('/admin/wallets'))
            ->salutation('L\'équipe Salang MLM');
    }

    public function toArray(object $notifiable): array
    {
        $anomalyCount = count($this->report['anomalies'] ?? []);

        return [
            'type' => 'optgateway_reconciliation_admin',
            'title' => 'Réconciliation OPTGateway',
            'scanned' => (int) ($this->report['scanned'] ?? 0),
            'settled' => (int) ($this->report['settled'] ?? 0),
            'failed' => (int) ($this->report['failed'] ?? 0),
            'skipped' => (int) ($this->report['skipped'] ?? 0),
            'anomaly_count' => $anomalyCount,
            'anomalies' => array_slice($this->report['anomalies'] ?? [], 0, 20),
            'message' => sprintf(
                'OPT recon: %d scanned, %d settled, %d failed, %d anomalies',
                (int) ($this->report['scanned'] ?? 0),
                (int) ($this->report['settled'] ?? 0),
                (int) ($this->report['failed'] ?? 0),
                $anomalyCount
            ),
            'action_url' => url('/admin/wallets'),
        ];
    }
}
