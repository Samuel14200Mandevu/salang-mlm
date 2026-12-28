<?php

// app/Models/Commission.php

namespace App\Models;

use App\Support\MlmPeriod;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Commission extends Model
{
    use HasFactory;

    protected $fillable = [
        'source_commission_history_id',
        'user_id',
        'from_user_id',
        'commission_period_id',
        'period',
        'type',
        'source',
        'amount',
        'percentage',
        'pv_used',
        'description',
        'notes',
        'order_id',
        'package_id',
        'product_id',
        'generation',
        'calculation_type',
        'status',
        'paid_at',
        'approved_at',
        'cancelled_at',
        'cancelled_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'percentage' => 'decimal:2',
        'pv_used' => 'decimal:2',
        'paid_at' => 'datetime',
        'approved_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'generation' => 'integer',
    ];

    // ============================================================
    // RELATIONS
    // ============================================================

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function fromUser()
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function package()
    {
        return $this->belongsTo(Package::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function period()
    {
        return $this->belongsTo(CommissionPeriod::class, 'commission_period_id');
    }

    public function sourceCommissionHistory()
    {
        return $this->belongsTo(CommissionHistory::class, 'source_commission_history_id');
    }

    // ============================================================
    // SCOPES
    // ============================================================

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopePaid($query)
    {
        return $query->where('status', 'paid');
    }

    /**
     * Bonus visibles côté membre : période non masquée + déjà payés.
     * Les lignes pending (calculées mais pas encore envoyées) restent réservées à la caisse.
     * Parrainage d’adhésion : déjà payé en cash, visible dans l’historique sans crédit portefeuille.
     * Profit POS cash (payé au guichet) : visible même sans FK commission_period_id.
     */
    public function scopeVisibleToMember($query)
    {
        return $query
            ->where('status', 'paid')
            ->where(function ($q) {
                $q->whereHas('period', fn ($p) => $p->where('is_hidden', false))
                    ->orWhere(function ($pos) {
                        $pos->where('type', 'cash_pos')
                            ->whereNull('commission_period_id');
                    });
            });
    }

    /**
     * Commissions affichables admin / caisse KPIs (période ≥ cutoff, non masquée).
     */
    public function scopeDisplayablePeriod($query)
    {
        $from = MlmPeriod::displayFrom();

        return $query->where(function ($q) use ($from) {
            $q->whereNull('period')
                ->orWhere('period', '')
                ->orWhere(function ($visible) use ($from) {
                    $visible->where('period', '>=', $from)
                        ->where(function ($periodLink) {
                            $periodLink->whereDoesntHave('period')
                                ->orWhereHas('period', fn ($p) => $p->where('is_hidden', false));
                        });
                });
        });
    }

    public function scopePendingPayableViaSystem($query)
    {
        return $query
            ->where('status', 'pending')
            ->whereHas('period', fn ($q) => $q->where('is_hidden', false)->where('is_historical', false));
    }

    public function scopeCancelled($query)
    {
        return $query->where('status', 'cancelled');
    }

    public function paymentSource(): string
    {
        if ($this->status !== 'paid') {
            return 'pending';
        }

        $periodModel = $this->commission_period_id
            ? $this->period()->first()
            : null;

        if ($periodModel?->is_historical) {
            return 'offline_historical';
        }

        return 'system';
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeType($query, $type)
    {
        return $query->where('type', $type);
    }

    public function scopePeriod($query, $period)
    {
        return $query->where('period', $period);
    }

    public function scopeDirect($query)
    {
        return $query->where('type', 'direct');
    }

    public function scopeIndirect($query)
    {
        return $query->where('type', 'indirect');
    }

    public function scopeLeadership($query)
    {
        return $query->where('type', 'leadership');
    }

    public function scopeRetail($query)
    {
        return $query->where('type', 'retail');
    }

    public function scopeSponsor($query)
    {
        return $query->where('type', 'sponsor');
    }

    public function scopeGlobal($query)
    {
        return $query->where('type', 'global');
    }

    public function scopeConsumer($query)
    {
        return $query->where('type', 'consumer');
    }

    // SCOPES PAR SOURCE
    public function scopeSource($query, $source)
    {
        return $query->where('source', $source);
    }

    public function scopePos($query)
    {
        return $query->where('source', 'pos');
    }

    public function scopeMlm($query)
    {
        return $query->where('source', 'mlm');
    }

    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeFromUser($query, $userId)
    {
        return $query->where('from_user_id', $userId);
    }

    public function scopeForPeriod($query, $period)
    {
        return $query->where('period', $period);
    }

    public function scopeForPackage($query, $packageId)
    {
        return $query->where('package_id', $packageId);
    }

    public function scopeForProduct($query, $productId)
    {
        return $query->where('product_id', $productId);
    }

    // ============================================================
    // ACCESSEURS
    // ============================================================

    public function getTypeLabelAttribute()
    {
        $labels = [
            'sponsor' => 'Commission de parrainage',
            'direct' => 'Bonus Direct',
            'indirect' => 'Bonus Indirect',
            'leadership' => 'Bonus Leadership',
            'cash_pos' => 'Profit POS',
            'retail' => 'Profit retail',
            'global' => 'Bonus global',
            'consumer' => 'Bonus consommateur',
        ];

        return $labels[$this->type] ?? ucfirst($this->type);
    }

    public function getStatusLabelAttribute()
    {
        $labels = [
            'pending' => 'En attente',
            'paid' => 'Payé',
            'approved' => 'Approuvé',
            'cancelled' => 'Annulé',
        ];

        return $labels[$this->status] ?? ucfirst($this->status);
    }

    /**
     * Parrainage d’adhésion : déjà payé en cash, hors portefeuille.
     */
    public function isCashPaidSponsorship(): bool
    {
        return $this->type === 'sponsor' && $this->status === 'paid';
    }

    public function memberPaidStatusLabel(): string
    {
        if ($this->status !== 'paid') {
            return $this->status === 'pending' ? 'En attente' : (string) $this->status_label;
        }

        return $this->isCashPaidSponsorship() ? 'Déjà payé' : 'En portefeuille';
    }

    public function memberHistoryLabel(): string
    {
        if ($this->type === 'sponsor') {
            $name = trim((string) ($this->fromUser?->name ?? ''));

            return $name !== ''
                ? 'Commission de parrainage de '.$name
                : 'Commission de parrainage';
        }

        return (string) ($this->type_label ?: 'Commission');
    }

    public function getStatusColorAttribute()
    {
        $colors = [
            'pending' => 'warning',
            'paid' => 'success',
            'approved' => 'success',
            'cancelled' => 'danger',
        ];

        return $colors[$this->status] ?? 'neutral';
    }

    public function getTypeColorAttribute()
    {
        $colors = [
            'sponsor' => 'primary',
            'direct' => 'blue',
            'indirect' => 'green',
            'leadership' => 'purple',
            'retail' => 'orange',
            'global' => 'gold',
            'consumer' => 'teal',
        ];

        return $colors[$this->type] ?? 'gray';
    }

    public function getTypeIconAttribute()
    {
        $icons = [
            'sponsor' => '',
            'direct' => '⬇',
            'indirect' => '↘',
            'leadership' => '',
            'retail' => '',
            'global' => '',
            'consumer' => '',
        ];

        return $icons[$this->type] ?? '';
    }

    // ✅ SOURCE LABEL
    public function getSourceLabelAttribute()
    {
        $labels = [
            'mlm' => 'Réseau MLM',
            'pos' => 'Vente POS (CASH)',
        ];

        return $labels[$this->source] ?? ucfirst($this->source);
    }

    public function getSourceBadgeAttribute()
    {
        $colors = [
            'mlm' => 'badge-primary',
            'pos' => 'badge-success',
        ];
        $color = $colors[$this->source] ?? 'badge-neutral';

        return '<span class="badge '.$color.'">'.$this->source_label.'</span>';
    }

    public function getFormattedAmountAttribute()
    {
        return '$'.number_format($this->amount, 2);
    }

    public function getItemNameAttribute()
    {
        if ($this->package_id && $this->package) {
            return $this->package->name;
        }

        if ($this->product_id && $this->product) {
            return $this->product->name;
        }

        return 'N/A';
    }

    public function getItemTypeAttribute()
    {
        if ($this->package_id) {
            return 'package';
        }

        if ($this->product_id) {
            return 'product';
        }

        return 'unknown';
    }

    public function getItemTypeLabelAttribute()
    {
        if ($this->package_id) {
            return 'Package';
        }

        if ($this->product_id) {
            return 'Produit';
        }

        return 'N/A';
    }

    public function getDescriptionWithDetailsAttribute()
    {
        $desc = $this->description;

        if ($this->fromUser) {
            $desc .= ' (de '.$this->fromUser->name.')';
        }

        if ($this->generation) {
            $desc .= ' - Génération '.$this->generation;
        }

        if ($this->package_id && $this->package) {
            $desc .= ' - Package: '.$this->package->name;
        }

        if ($this->product_id && $this->product) {
            $desc .= ' - Produit: '.$this->product->name;
        }

        return $desc;
    }

    public function getIsPaidAttribute()
    {
        return $this->status === 'paid';
    }

    public function getIsPendingAttribute()
    {
        return $this->status === 'pending';
    }

    public function getIsCancelledAttribute()
    {
        return $this->status === 'cancelled';
    }

    public function getIsApprovedAttribute()
    {
        return $this->status === 'approved';
    }

    // ============================================================
    // MÉTHODES
    // ============================================================

    public function markAsPaid()
    {
        $this->status = 'paid';
        $this->paid_at = now();
        $this->save();
    }

    public function markAsApproved()
    {
        $this->status = 'approved';
        $this->approved_at = now();
        $this->save();
    }

    public function markAsCancelled($reason = null)
    {
        $this->status = 'cancelled';
        if ($reason) {
            $this->notes = $reason;
        }
        $this->save();
    }

    public function isForPackage()
    {
        return ! is_null($this->package_id);
    }

    public function isForProduct()
    {
        return ! is_null($this->product_id);
    }

    public function isSponsor()
    {
        return $this->type === 'sponsor';
    }

    public function isDirect()
    {
        return $this->type === 'direct';
    }

    public function isIndirect()
    {
        return $this->type === 'indirect';
    }

    public function isLeadership()
    {
        return $this->type === 'leadership';
    }

    public function isRetail()
    {
        return $this->type === 'retail';
    }

    public function isGlobal()
    {
        return $this->type === 'global';
    }

    // ✅ MÉTHODES SOURCE
    public function isPos()
    {
        return $this->source === 'pos';
    }

    public function isMlm()
    {
        return $this->source === 'mlm';
    }

    public function getFromUserNameAttribute()
    {
        return $this->fromUser ? $this->fromUser->name : 'Système';
    }

    public function getToUserNameAttribute()
    {
        return $this->user ? $this->user->name : 'N/A';
    }

    public function getOrderNumberAttribute()
    {
        return $this->order ? $this->order->order_number : 'N/A';
    }

    public function getAmountFormattedAttribute()
    {
        return '$'.number_format($this->amount, 2);
    }

    public function getPercentageFormattedAttribute()
    {
        return $this->percentage ? $this->percentage.'%' : 'N/A';
    }

    public function getCreatedAtFormattedAttribute()
    {
        return $this->created_at->format('d/m/Y H:i');
    }

    public function getPaidAtFormattedAttribute()
    {
        return $this->paid_at ? $this->paid_at->format('d/m/Y H:i') : 'N/A';
    }

    public function getStatusBadgeAttribute()
    {
        $colors = [
            'pending' => 'warning',
            'paid' => 'success',
            'approved' => 'info',
            'cancelled' => 'danger',
        ];
        $color = $colors[$this->status] ?? 'secondary';

        return '<span class="badge badge-'.$color.'">'.$this->status_label.'</span>';
    }

    public function getTypeBadgeAttribute()
    {
        $color = $this->type_color;

        return '<span class="badge badge-'.$color.'">'.$this->type_icon.' '.$this->type_label.'</span>';
    }

    public function getDetailsAttribute()
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'user_name' => $this->to_user_name,
            'from_user_id' => $this->from_user_id,
            'from_user_name' => $this->from_user_name,
            'type' => $this->type,
            'type_label' => $this->type_label,
            'type_color' => $this->type_color,
            'type_icon' => $this->type_icon,
            'source' => $this->source,
            'source_label' => $this->source_label,
            'amount' => $this->amount,
            'amount_formatted' => $this->amount_formatted,
            'percentage' => $this->percentage,
            'percentage_formatted' => $this->percentage_formatted,
            'description' => $this->description,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'status_color' => $this->status_color,
            'order_id' => $this->order_id,
            'order_number' => $this->order_number,
            'package_id' => $this->package_id,
            'product_id' => $this->product_id,
            'item_name' => $this->item_name,
            'item_type' => $this->item_type,
            'item_type_label' => $this->item_type_label,
            'generation' => $this->generation,
            'period' => $this->period,
            'created_at' => $this->created_at_formatted,
            'paid_at' => $this->paid_at_formatted,
            'is_paid' => $this->is_paid,
            'is_pending' => $this->is_pending,
            'is_cancelled' => $this->is_cancelled,
            'is_approved' => $this->is_approved,
            'is_pos' => $this->is_pos,
            'is_mlm' => $this->is_mlm,
        ];
    }
}
