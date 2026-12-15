<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'wallet_id',
        'order_id',
        'type',
        'amount',
        'fee',
        'net_amount',
        'balance_before',
        'balance_after',
        'status',
        'reference',
        'transaction_id',
        'provider',
        'description',
        'metadata',
        'completed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'fee' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'balance_before' => 'decimal:2',
        'balance_after' => 'decimal:2',
        'metadata' => 'array',
        'completed_at' => 'datetime',
    ];

    // ============================================================
    // RELATIONS
    // ============================================================
    
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function wallet()
    {
        return $this->belongsTo(Wallet::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    // ============================================================
    // SCOPES
    // ============================================================
    
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeFailed($query)
    {
        return $query->where('status', 'failed');
    }

    /**
     * Masque les dépôts que le membre a retirés de son historique UI.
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
        if ($this->isHiddenByMember()) {
            return false;
        }

        if ($this->type === 'deposit') {
            return in_array($this->status, ['pending', 'failed', 'cancelled', 'completed'], true);
        }

        // Retraits ledger (y compris orphelins sans ligne Withdrawal liée).
        if ($this->type === 'withdrawal') {
            return in_array($this->status, ['pending', 'failed', 'cancelled', 'completed'], true);
        }

        // Remboursements / retours de fonds : masquage historique uniquement.
        if ($this->type === 'refund') {
            return in_array($this->status, ['completed', 'failed', 'cancelled'], true);
        }

        return false;
    }

    /**
     * Retrait lié (metadata.withdrawal_id ou rapprochement montant / date).
     */
    public function relatedWithdrawal(): ?Withdrawal
    {
        if ($this->type !== 'withdrawal') {
            return null;
        }

        $meta = is_array($this->metadata) ? $this->metadata : [];
        if (is_string($this->metadata)) {
            $decoded = json_decode($this->metadata, true);
            $meta = is_array($decoded) ? $decoded : [];
        }

        $withdrawalId = data_get($meta, 'withdrawal_id');
        if (filled($withdrawalId)) {
            $found = Withdrawal::query()
                ->where('user_id', $this->user_id)
                ->where('id', (int) $withdrawalId)
                ->first();
            if ($found) {
                return $found;
            }
        }

        if (! $this->created_at) {
            return null;
        }

        $amount = abs((float) $this->amount);

        return Withdrawal::query()
            ->where('user_id', $this->user_id)
            ->whereBetween('created_at', [
                $this->created_at->copy()->subMinutes(30),
                $this->created_at->copy()->addMinutes(30),
            ])
            ->whereRaw('ABS(amount - ?) < 0.009', [$amount])
            ->orderByDesc('id')
            ->first();
    }

    public function scopeType($query, $type)
    {
        return $query->where('type', $type);
    }

    public function scopeCommission($query)
    {
        return $query->where('type', 'commission');
    }

    public function scopeWithdrawal($query)
    {
        return $query->where('type', 'withdrawal');
    }

    public function scopeDeposit($query)
    {
        return $query->where('type', 'deposit');
    }

    public function scopeByProvider($query, $provider)
    {
        return $query->where('provider', $provider);
    }

    public function scopeByReference($query, $reference)
    {
        return $query->where('reference', $reference);
    }

    public function scopeByTransactionId($query, $transactionId)
    {
        return $query->where('transaction_id', $transactionId);
    }

    // ============================================================
    // ATTRIBUTS ACCESSIBLES
    // ============================================================
    
    public function getTypeLabelAttribute()
    {
        // Crédit après retrait annulé / échoué / rejeté — jamais « Dépôt ».
        if ($this->isWithdrawalFundReturn()) {
            return $this->isGuichetFundReturn() ? 'Retour de fonds' : 'Remboursement';
        }

        if ($this->type === 'commission') {
            return $this->commissionCreditLabel();
        }

        $labels = [
            'commission' => 'Commission',
            'withdrawal' => 'Retrait',
            'deposit' => 'Dépôt',
            'purchase' => 'Achat',
            'refund' => 'Remboursement',
            'adjustment' => 'Ajustement',
        ];
        return $labels[$this->type] ?? ucfirst($this->type);
    }

    /**
     * Libellé historique pour un crédit système (parrainage / Cash POS / autre).
     */
    public function commissionCreditLabel(): string
    {
        $kind = (string) data_get($this->metadata, 'type', '');

        return match ($kind) {
            'sponsor' => 'Commission de parrainage',
            'cash_pos' => 'Profit POS',
            'direct' => 'Bonus Direct',
            'indirect' => 'Bonus Indirect',
            'leadership' => 'Bonus Leadership',
            default => 'Crédit commission',
        };
    }

    /**
     * Recrédit portefeuille lié à un retrait (guichet annulé, rejet admin, échec).
     * Inclut le legacy type=deposit « Remboursement pour retrait rejeté ».
     */
    public function isWithdrawalFundReturn(): bool
    {
        if (! in_array($this->type, ['refund', 'deposit'], true)) {
            return false;
        }

        $description = mb_strtolower((string) ($this->description ?? ''));

        return str_contains($description, 'retour de fonds')
            || str_contains($description, 'recréditation retrait')
            || str_contains($description, 'recredit')
            || str_contains($description, 'retrait guichet annulé')
            || str_contains($description, 'retrait annulé')
            || str_contains($description, 'remboursement pour retrait')
            || str_contains($description, 'retrait rejeté')
            || str_contains($description, 'cancellation of withdrawal');
    }

    /**
     * Annulation guichet (libellé « Retour de fonds »).
     */
    public function isGuichetFundReturn(): bool
    {
        if (! $this->isWithdrawalFundReturn()) {
            return false;
        }

        $description = mb_strtolower((string) ($this->description ?? ''));

        return str_contains($description, 'retour de fonds')
            || str_contains($description, 'retrait guichet')
            || str_contains($description, 'recréditation retrait');
    }

    /**
     * Crédit portefeuille qui ne doit jamais être présenté comme un dépôt.
     */
    public function isRefundLike(): bool
    {
        return $this->type === 'refund' || $this->isWithdrawalFundReturn();
    }

    public function getStatusLabelAttribute()
    {
        $labels = [
            'pending' => 'En attente',
            'completed' => 'Complété',
            'failed' => 'Échoué',
            'cancelled' => 'Annulé',
            'processing' => 'En traitement',
        ];
        return $labels[$this->status] ?? ucfirst($this->status);
    }

    /**
     * Payload UI pour le détail inline portefeuille (feuille / overlay).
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
        $type = (string) $this->type;
        $isGuichetRefund = $this->isGuichetFundReturn();
        $isWithdrawalFundReturn = $this->isWithdrawalFundReturn();
        $isRefundLike = $this->isRefundLike();
        $amount = (float) $this->amount;
        $dateSource = $this->completed_at ?? $this->created_at;
        $reference = $this->reference
            ?: ($this->transaction_id
                ?: ('#TX-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT)));

        $isCancelled = $status === 'cancelled';
        $isFailed = $status === 'failed';
        $isPending = in_array($status, ['pending', 'processing'], true);

        if ($isRefundLike && ! $isFailed && ! $isPending) {
            if ($isGuichetRefund) {
                $screen = [
                    'variant' => 'approved',
                    'title' => 'Retour de fonds',
                    'subtitle' => 'Ce retrait a été annulé. Le montant a été recrédité sur votre portefeuille.',
                    'icon' => 'check',
                ];
            } elseif ($isWithdrawalFundReturn) {
                $screen = [
                    'variant' => 'approved',
                    'title' => 'Remboursement effectué',
                    'subtitle' => 'Ce retrait a échoué. Le montant a été remis sur votre portefeuille.',
                    'icon' => 'check',
                ];
            } else {
                $screen = [
                    'variant' => 'approved',
                    'title' => 'Remboursement effectué',
                    'subtitle' => $this->description ?: 'Le montant a été recrédité sur votre portefeuille.',
                    'icon' => 'check',
                ];
            }
        } elseif ($isCancelled) {
            $screen = [
                'variant' => 'cancelled',
                'title' => 'Opération annulée',
                'subtitle' => $this->description ?: 'Cette opération a été annulée.',
                'icon' => 'x',
            ];
        } elseif ($isFailed) {
            $screen = [
                'variant' => 'failed',
                'title' => 'Opération échouée',
                'subtitle' => $this->description ?: 'Veuillez choisir une autre méthode de paiement.',
                'icon' => 'x',
            ];
        } elseif ($isPending) {
            $screen = [
                'variant' => $status === 'processing' ? 'processing' : 'pending',
                'title' => $type === 'withdrawal' ? 'Retrait en attente' : ($type === 'deposit' ? 'Dépôt en cours' : 'Opération en cours'),
                'subtitle' => $this->description ?: 'Cette opération est encore en cours de traitement.',
                'icon' => 'clock',
            ];
        } else {
            $screen = match ($type) {
                'deposit' => [
                    'variant' => 'success',
                    'title' => 'Paiement réussi !',
                    'subtitle' => 'Votre dépôt a été traité avec succès !',
                    'icon' => 'check',
                ],
                'withdrawal' => [
                    'variant' => 'success',
                    'title' => 'Paiement réussi !',
                    'subtitle' => 'Votre retrait a été traité avec succès !',
                    'icon' => 'check',
                ],
                'commission' => [
                    'variant' => 'success',
                    'title' => $this->commissionCreditLabel(),
                    'subtitle' => $this->description
                        ?: 'Crédit système ajouté à votre portefeuille.',
                    'icon' => 'check',
                ],
                'adjustment' => [
                    'variant' => 'success',
                    'title' => 'Ajustement de solde',
                    'subtitle' => $this->description
                        ?: 'Solde modifié par un administrateur.',
                    'icon' => 'check',
                ],
                'refund' => [
                    'variant' => 'approved',
                    'title' => 'Remboursement effectué',
                    'subtitle' => 'Le montant a été recrédité sur votre portefeuille.',
                    'icon' => 'check',
                ],
                default => [
                    'variant' => 'success',
                    'title' => 'Paiement réussi !',
                    'subtitle' => 'Votre opération a été traitée avec succès !',
                    'icon' => 'check',
                ],
            };
        }

        return [
            'id' => $this->id,
            'variant' => $screen['variant'],
            'title' => $screen['title'],
            'subtitle' => $screen['subtitle'],
            'icon' => $screen['icon'],
            'amount' => ($amount > 0 ? '+' : '').'$'.number_format($amount, 2),
            'type' => $this->type_label,
            'date' => $dateSource?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? '—',
            'reference' => $reference,
            'status' => $this->status_label,
        ];
    }

    public function getStatusColorAttribute()
    {
        $colors = [
            'pending' => 'yellow',
            'processing' => 'blue',
            'completed' => 'green',
            'failed' => 'red',
            'cancelled' => 'gray',
        ];
        return $colors[$this->status] ?? 'gray';
    }

    public function getStatusBadgeAttribute()
    {
        $badges = [
            'pending' => 'warning',
            'processing' => 'info',
            'completed' => 'success',
            'failed' => 'danger',
            'cancelled' => 'secondary',
        ];
        return $badges[$this->status] ?? 'secondary';
    }

    public function getFormattedAmountAttribute()
    {
        // refund = crédit portefeuille (retour / remboursement commande), pas un débit.
        $sign = in_array($this->type, ['withdrawal', 'purchase'], true) || (float) $this->amount < 0
            ? '-'
            : '+';

        return $sign.'$'.number_format(abs((float) $this->amount), 2);
    }

    public function getAmountWithSignAttribute()
    {
        $sign = in_array($this->type, ['withdrawal', 'purchase'], true) || (float) $this->amount < 0
            ? '-'
            : '+';

        return $sign.number_format(abs((float) $this->amount), 2);
    }

    public function getTypeIconAttribute()
    {
        $icons = [
            'commission' => 'coins',
            'withdrawal' => 'arrow-right',
            'deposit' => 'arrow-left',
            'purchase' => 'shopping-cart',
            'refund' => 'rotate-left',
            'adjustment' => 'sliders',
        ];
        return $icons[$this->type] ?? 'circle';
    }

    public function getProviderLabelAttribute()
    {
        $labels = [
            'orange' => 'Orange Money',
            'airtel' => 'Airtel Money',
            'mpesa' => 'M-Pesa',
            'crypto' => 'Cryptomonnaie',
            'binance' => 'Binance Pay',
            'coinbase' => 'Coinbase',
        ];
        return $labels[$this->provider] ?? ucfirst($this->provider);
    }

    public function getProviderIconAttribute()
    {
        $icons = [
            'orange' => '🟠',
            'airtel' => '🔴',
            'mpesa' => '🟢',
            'crypto' => '₿',
            'binance' => '🟡',
            'coinbase' => '🔵',
        ];
        return $icons[$this->provider] ?? '💰';
    }

    // ============================================================
    // MÉTHODES UTILITAIRES
    // ============================================================
    
    public function isCompleted()
    {
        return $this->status === 'completed';
    }

    public function isPending()
    {
        return $this->status === 'pending';
    }

    public function isFailed()
    {
        return $this->status === 'failed';
    }

    public function isCommission()
    {
        return $this->type === 'commission';
    }

    public function isWithdrawal()
    {
        return $this->type === 'withdrawal';
    }

    public function isDeposit()
    {
        return $this->type === 'deposit';
    }

    public function isMobileMoney()
    {
        return in_array($this->provider, ['orange', 'airtel', 'mpesa']);
    }

    public function isCrypto()
    {
        return $this->provider === 'crypto';
    }

    public function markAsCompleted()
    {
        $this->status = 'completed';
        $this->completed_at = now();
        $this->save();
    }

    public function markAsFailed()
    {
        $this->status = 'failed';
        $this->save();
    }

    public function markAsProcessing()
    {
        $this->status = 'processing';
        $this->save();
    }

    // ============================================================
    // SCOPES STATISTIQUES
    // ============================================================
    
    public static function getTotalDeposits($userId = null)
    {
        $query = self::deposit()->completed();
        if ($userId) {
            $query->where('user_id', $userId);
        }
        return $query->sum('amount');
    }

    public static function getTotalWithdrawals($userId = null)
    {
        $query = self::withdrawal()->completed();
        if ($userId) {
            $query->where('user_id', $userId);
        }
        return $query->sum('amount');
    }

    public static function getTotalCommissions($userId = null)
    {
        $query = self::commission()->completed();
        if ($userId) {
            $query->where('user_id', $userId);
        }
        return $query->sum('amount');
    }

    public static function getBalance($userId)
    {
        $deposits = self::deposit()->completed()->where('user_id', $userId)->sum('amount');
        $withdrawals = self::withdrawal()->completed()->where('user_id', $userId)->sum('amount');
        $commissions = self::commission()->completed()->where('user_id', $userId)->sum('amount');
        
        return $deposits + $commissions - $withdrawals;
    }
}