<?php

// app/Notifications/CommissionPaidNotification.php

namespace App\Notifications;

use App\Helpers\NotificationHelper;
use App\Models\Commission;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CommissionPaidNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected $amount;

    protected $type;

    protected $commissionId;

    public function __construct($amount, $type, $commissionId)
    {
        $this->amount = $amount;
        $this->type = $type;
        $this->commissionId = $commissionId;
    }

    public function via($notifiable)
    {
        return ['mail', 'database'];
    }

    public function toMail($notifiable)
    {
        $typeLabel = NotificationHelper::getCommissionTypeLabel($this->type);
        $amount = NotificationHelper::formatAmount($this->amount);

        if ($this->isCashSponsorship()) {
            $fromName = $this->sponsorshipFromName();
            $fromLine = $fromName !== ''
                ? "Vous avez reçu {$amount} de commission de parrainage de {$fromName}."
                : "Vous avez reçu {$amount} de commission de parrainage.";

            return (new MailMessage)
                ->subject(NotificationHelper::getNotificationSubject('commission_paid', [
                    'amount' => $this->amount,
                ]))
                ->greeting('Bonjour '.$notifiable->name.',')
                ->line($fromLine)
                ->line('Cette commission vous a déjà été payée.')
                ->action('Voir l’historique', url('/commissions?type=sponsor'))
                ->line('')
                ->line('Cordialement,')
                ->salutation("L'équipe Salang");
        }

        return (new MailMessage)
            ->subject(NotificationHelper::getNotificationSubject('commission_paid', [
                'amount' => $this->amount,
            ]))
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line('Nous vous informons qu\'une nouvelle commission a été créditée sur votre compte.')
            ->line('')
            ->line('Détails de la commission :')
            ->line("- Type : {$typeLabel}")
            ->line("- Montant : {$amount}")
            ->line('')
            ->line('Cette commission a été automatiquement ajoutée à votre portefeuille.')
            ->action('Consulter mon portefeuille', url('/wallet'))
            ->line('')
            ->line('Cordialement,')
            ->salutation("L'équipe Salang");
    }

    public function toArray($notifiable)
    {
        $typeLabel = NotificationHelper::getCommissionTypeLabel($this->type);
        $amount = NotificationHelper::formatAmount($this->amount);

        if ($this->isCashSponsorship()) {
            $fromName = $this->sponsorshipFromName();
            $message = $fromName !== ''
                ? "Vous avez reçu {$amount} de commission de parrainage de {$fromName}."
                : "Vous avez reçu {$amount} de commission de parrainage.";

            return [
                'type' => 'commission_paid',
                'category' => 'finance',
                'ui' => 'success',
                'ui_type' => 'success',
                'title' => 'Commission de parrainage reçue',
                'amount' => $this->amount,
                'commission_type' => $this->type,
                'commission_id' => $this->commissionId,
                'message' => $message,
                'action_url' => url('/commissions?type=sponsor'),
                'url' => url('/commissions?type=sponsor'),
                'detail' => $fromName !== ''
                    ? "Commission de parrainage de {$fromName} · {$amount}"
                    : "{$typeLabel} · {$amount}",
            ];
        }

        return [
            'type' => 'commission_paid',
            'category' => 'finance',
            'ui' => 'success',
            'ui_type' => 'success',
            'title' => 'Commission créditée',
            'amount' => $this->amount,
            'commission_type' => $this->type,
            'commission_id' => $this->commissionId,
            'message' => NotificationHelper::getNotificationMessage([
                'type' => 'commission_paid',
                'amount' => $this->amount,
                'commission_type' => $this->type,
            ]),
            'action_url' => url('/wallet'),
            'url' => url('/wallet'),
            'detail' => "{$typeLabel} · {$amount}",
        ];
    }

    private function isCashSponsorship(): bool
    {
        return $this->type === 'sponsor';
    }

    private function sponsorshipFromName(): string
    {
        $commission = Commission::query()
            ->with('fromUser:id,name')
            ->find($this->commissionId);

        return trim((string) ($commission?->fromUser?->name ?? ''));
    }
}
