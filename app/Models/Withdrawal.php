<?php
// app/Models/Withdrawal.php

namespace App\Models;

use App\Support\OptGatewayChannels;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Withdrawal extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'wallet_id',
        'amount',
        'fee',
        'net_amount',
        'method',
        'payment_address',
        'phone_number',
        'bank_details',
        'status',
        'notes',
        'metadata',
        'processed_at',
        'completed_at',
        'cashier_id',
        'receipt_number',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'fee' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'metadata' => 'array',
        'processed_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function wallet()
    {
        return $this->belongsTo(Wallet::class);
    }

    public function cashier()
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    /**
     * Masque les retraits que le membre a retirés de son historique UI.
     */
    public function scopeVisibleToMember($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('metadata')
                ->orWhereNull('metadata->hidden_by_member')
                ->orWhere('metadata->hidden_by_member', false);
        });
    }

    public function isHiddenByMember(): bool
    {
        $meta = is_array($this->metadata) ? $this->metadata : [];

        return (bool) ($meta['hidden_by_member'] ?? false);
    }

    public function canBeDismissedByMember(): bool
    {
        return in_array($this->status, ['pending', 'failed', 'cancelled', 'rejected', 'completed'], true)
            && ! $this->isHiddenByMember();
    }

    public function getStatusLabelAttribute()
    {
        $labels = [
            'pending' => 'En attente',
            'approved' => '2ᵉ validation',
            'processing' => 'Transfert à confirmer',
            'completed' => 'Terminé',
            'rejected' => 'Refusé',
            'failed' => 'Échec',
            'cancelled' => 'Annulé',
        ];
        return $labels[$this->status] ?? ucfirst($this->status);
    }

    public static function dualApprovalThreshold(): float
    {
        return max(0.0, (float) config('payment.limits.dual_approval_threshold', 200));
    }

    public function requiresDualApproval(): bool
    {
        $threshold = self::dualApprovalThreshold();

        return $threshold > 0 && (float) $this->amount >= $threshold;
    }

    public function firstApproverId(): ?int
    {
        $id = data_get($this->metadata, 'first_approver_id');

        return filled($id) ? (int) $id : null;
    }

    public function awaitsSecondApproval(): bool
    {
        return $this->status === 'approved' && $this->requiresDualApproval();
    }

    public function awaitsTransferConfirmation(): bool
    {
        return $this->status === 'processing'
            && (bool) data_get($this->metadata, 'payout_authorized');
    }

    /**
     * Statuts encore réservés sur pending_balance.
     *
     * @return list<string>
     */
    public static function reservedStatuses(): array
    {
        return ['pending', 'approved', 'processing'];
    }

    /**
     * Payload UI pour le détail inline (feuille / overlay).
     *
     * @return array{
     *     id: int|string,
     *     variant: string,
     *     title: string,
     *     subtitle: string,
     *     icon: string,
     *     amount: string,
     *     type: string,
     *     date: string,
     *     reference: string,
     *     status: string
     * }
     */
    public function memberDetailPayload(): array
    {
        $status = (string) $this->status;
        $methodLabels = [
            'guichet' => 'Guichet',
            'crypto' => 'Crypto',
            'mobile_money' => 'Mobile Money',
            'bank' => 'Banque',
        ];
        $method = $methodLabels[$this->method] ?? ucfirst((string) $this->method);
        if ($this->method === 'mobile_money') {
            $channel = data_get($this->metadata, 'channel_label')
                ?: OptGatewayChannels::label((string) ($this->payment_address ?? 'mobile_money'));
            $method = 'Opérateurs · '.$channel;
        }

        $dateSource = $this->completed_at ?? $this->processed_at ?? $this->created_at;
        $reference = $this->receipt_number
            ?: ('#WD-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT));

        $screen = match ($status) {
            'completed' => [
                'variant' => 'success',
                'title' => 'Paiement réussi !',
                'subtitle' => 'Votre retrait a été traité avec succès !',
                'icon' => 'check',
            ],
            'approved' => [
                'variant' => 'approved',
                'title' => 'Retrait approuvé !',
                'subtitle' => 'Votre demande a été approuvée. Le transfert sera finalisé sous peu.',
                'icon' => 'check',
            ],
            'processing' => [
                'variant' => 'processing',
                'title' => 'Transfert en cours',
                'subtitle' => $this->awaitsTransferConfirmation()
                    ? 'Le transfert Mobile Money est autorisé. Vous serez notifié dès confirmation de l’envoi.'
                    : 'Votre retrait est en cours de traitement.',
                'icon' => 'clock',
            ],
            'pending' => [
                'variant' => 'pending',
                'title' => 'Retrait en attente',
                'subtitle' => match ($this->method) {
                    'guichet' => 'Présentez-vous au guichet pour retirer vos espèces.',
                    'mobile_money' => 'Demande Mobile Money enregistrée. Après validation, l’équipe envoie les fonds puis confirme le transfert.',
                    default => 'Votre demande est enregistrée et en attente de validation.',
                },
                'icon' => 'clock',
            ],
            'rejected' => [
                'variant' => 'failed',
                'title' => 'Retrait refusé',
                'subtitle' => $this->notes
                    ?: 'Votre demande de retrait a été refusée. Veuillez choisir une autre méthode.',
                'icon' => 'x',
            ],
            'cancelled' => [
                'variant' => 'cancelled',
                'title' => 'Retrait annulé',
                'subtitle' => $this->notes && ! str_starts_with((string) $this->notes, 'Rejeté:')
                    ? $this->notes
                    : 'Ce retrait a été annulé. Le montant a été recrédité sur votre portefeuille.',
                'icon' => 'x',
            ],
            'failed' => [
                'variant' => 'failed',
                'title' => 'Retrait refusé',
                'subtitle' => $this->notes
                    ?: 'Veuillez choisir une autre méthode de paiement.',
                'icon' => 'x',
            ],
            default => [
                'variant' => 'pending',
                'title' => 'Détail du retrait',
                'subtitle' => 'Statut : '.ucfirst($status),
                'icon' => 'clock',
            ],
        };

        return [
            'id' => $this->id,
            'variant' => $screen['variant'],
            'title' => $screen['title'],
            'subtitle' => $screen['subtitle'],
            'icon' => $screen['icon'],
            'amount' => '-$'.number_format((float) $this->amount, 2),
            'type' => $method,
            'date' => $dateSource?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—',
            'reference' => $reference,
            'status' => $this->status_label,
        ];
    }

    public function getStatusColorAttribute()
    {
        $colors = [
            'pending' => 'yellow',
            'approved' => 'blue',
            'completed' => 'green',
            'rejected' => 'red',
            'failed' => 'red',
        ];
        return $colors[$this->status] ?? 'gray';
    }

    /**
     * Faits structurés pour l’écran admin (sans tags techniques [bonus_phase=…]).
     *
     * @return list<array{label: string, value: string}>
     */
    public function adminPaymentFacts(): array
    {
        $facts = [];
        $meta = is_array($this->metadata) ? $this->metadata : [];
        $rawNotes = is_string($this->notes) ? $this->notes : '';

        $phase = data_get($meta, 'bonus_phase');
        if (! filled($phase) && preg_match('/\[bonus_phase=(direct|il|cash_pos|sponsor)\]/', $rawNotes, $m)) {
            $phase = $m[1];
        }
        if (filled($phase)) {
            $facts[] = [
                'label' => 'Phase',
                'value' => match ((string) $phase) {
                    'il' => 'Indirect & Leadership',
                    'cash_pos' => 'Cash POS',
                    'sponsor' => 'Commission de parrainage',
                    default => 'Direct',
                },
            ];
        }

        $paidOn = data_get($meta, 'paid_on');
        if (! filled($paidOn) && preg_match('/\[paid_on=(\d{4}-\d{2}-\d{2})\]/', $rawNotes, $m)) {
            $paidOn = $m[1];
        }
        if (filled($paidOn)) {
            try {
                $paidOnLabel = \Carbon\Carbon::createFromFormat('Y-m-d', (string) $paidOn)->format('d/m/Y');
            } catch (\Throwable) {
                $paidOnLabel = (string) $paidOn;
            }
            $facts[] = ['label' => 'Date paiement', 'value' => $paidOnLabel];
        }

        if ($this->cashier) {
            $facts[] = ['label' => 'Caissier', 'value' => (string) $this->cashier->name];
        } elseif (filled(data_get($meta, 'source'))) {
            $source = (string) data_get($meta, 'source');
            if ($source === 'guichet_cashier') {
                $facts[] = ['label' => 'Origine', 'value' => 'Initié au guichet'];
            }
        }

        $cleanNotes = preg_replace('/\[[^\]]+\]/', '', $rawNotes) ?? '';
        $segments = preg_split('/\s*\|\s*/', $cleanNotes) ?: [];
        $timeline = [];
        $summaryBits = [];

        foreach ($segments as $segment) {
            $segment = trim(preg_replace('/\s+/', ' ', $segment) ?? '');
            if ($segment === '') {
                continue;
            }
            if (preg_match('/^(Remis au guichet|Annulé|Rejeté|1ʳᵉ validation)/ui', $segment)) {
                $timeline[] = $segment;
                continue;
            }
            foreach (preg_split('/\s*·\s*/u', $segment) ?: [] as $bit) {
                $bit = trim($bit);
                if ($bit === '') {
                    continue;
                }
                if (preg_match('/^date paiement\s+(.+)$/ui', $bit, $dm)) {
                    if (! collect($facts)->contains(fn ($f) => $f['label'] === 'Date paiement')) {
                        $facts[] = ['label' => 'Date paiement', 'value' => trim($dm[1])];
                    }
                    continue;
                }
                if (preg_match('/^paiement\s+(.+)$/ui', $bit, $pm)) {
                    if (! collect($facts)->contains(fn ($f) => $f['label'] === 'Phase')) {
                        $facts[] = ['label' => 'Phase', 'value' => trim($pm[1])];
                    }
                    continue;
                }
                if (preg_match('/^initi[ée]\s+au comptoir\s+par\s+(.+)$/ui', $bit, $im)) {
                    $facts[] = ['label' => 'Initié par', 'value' => trim($im[1])];
                    continue;
                }
                if (preg_match('/^retrait guichet$/ui', $bit)) {
                    continue;
                }
                $summaryBits[] = $bit;
            }
        }

        foreach ($timeline as $event) {
            $facts[] = ['label' => 'Événement', 'value' => $event];
        }

        $leftover = trim(implode(' · ', $summaryBits));
        if ($leftover !== '') {
            $facts[] = ['label' => 'Notes', 'value' => $leftover];
        }

        return $facts;
    }

    public function getMethodLabelAttribute()
    {
        $labels = [
            'guichet' => 'Guichet (espèces)',
            'crypto' => 'Cryptocurrency',
            'mobile_money' => 'Mobile Money',
            'bank' => 'Virement bancaire',
            'bank_transfer' => 'Bank Transfer',
            'paypal' => 'PayPal',
        ];
        return $labels[$this->method] ?? ucfirst($this->method);
    }

    public function getFormattedAmountAttribute()
    {
        return '$' . number_format($this->amount, 2);
    }

    public function getFormattedNetAmountAttribute()
    {
        return '$' . number_format($this->net_amount, 2);
    }

    public function getFormattedFeeAttribute()
    {
        return '$' . number_format($this->fee, 2);
    }

    public function isPending()
    {
        return $this->status === 'pending';
    }

    public function isApproved()
    {
        return $this->status === 'approved';
    }

    public function isCompleted()
    {
        return $this->status === 'completed';
    }

    public function isRejected()
    {
        return $this->status === 'rejected';
    }

    public function approve()
    {
        $this->status = 'approved';
        $this->processed_at = now();
        $this->save();
    }

    public function complete()
    {
        $this->status = 'completed';
        $this->completed_at = now();
        $this->save();
    }

    public function reject($reason = null)
    {
        $this->status = 'rejected';
        if ($reason) {
            $this->notes = $reason;
        }
        $this->save();
    }
}