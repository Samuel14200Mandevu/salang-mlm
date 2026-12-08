<?php
// app/Models/Withdrawal.php

namespace App\Models;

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
        return in_array($this->status, ['pending', 'failed', 'cancelled', 'rejected', 'completed', 'approved'], true)
            && ! $this->isHiddenByMember();
    }

    public function getStatusLabelAttribute()
    {
        $labels = [
            'pending' => 'Pending',
            'approved' => 'Approved',
            'completed' => 'Completed',
            'rejected' => 'Rejected',
            'failed' => 'Failed',
            'cancelled' => 'Cancelled',
        ];
        return $labels[$this->status] ?? ucfirst($this->status);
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