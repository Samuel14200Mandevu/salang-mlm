<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WithdrawalDualApprovalAdminNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        protected Withdrawal $withdrawal,
        protected User $firstApprover,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $amount = number_format((float) $this->withdrawal->amount, 2, '.', ' ');

        return (new MailMessage)
            ->subject('2ᵉ validation retrait requise — Salang MLM')
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line('Un gros retrait attend une deuxième validation (validateur différent).')
            ->line('**Retrait :** #'.$this->withdrawal->id)
            ->line('**Montant :** $'.$amount)
            ->line('**Méthode :** '.$this->withdrawal->method_label)
            ->line('**1ʳᵉ validation :** '.$this->firstApprover->name)
            ->action('Ouvrir le retrait', url('/admin/withdrawals/'.$this->withdrawal->id))
            ->salutation('L\'équipe Salang MLM');
    }

    public function toArray(object $notifiable): array
    {
        $amount = number_format((float) $this->withdrawal->amount, 2, '.', ' ');

        return [
            'type' => 'withdrawal_dual_approval_admin',
            'title' => '2ᵉ validation retrait',
            'withdrawal_id' => $this->withdrawal->id,
            'amount' => (float) $this->withdrawal->amount,
            'method' => $this->withdrawal->method,
            'first_approver_id' => $this->firstApprover->id,
            'first_approver_name' => $this->firstApprover->name,
            'message' => 'Retrait #'.$this->withdrawal->id.' ($'.$amount.') : 2ᵉ validation requise.',
            'action_url' => url('/admin/withdrawals/'.$this->withdrawal->id),
        ];
    }
}
