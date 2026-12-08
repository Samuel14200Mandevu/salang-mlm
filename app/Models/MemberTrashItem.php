<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MemberTrashItem extends Model
{
    protected $fillable = [
        'user_id',
        'item_type',
        'action',
        'source_type',
        'source_id',
        'amount',
        'currency',
        'reference',
        'method',
        'provider',
        'status_before',
        'status_after',
        'title',
        'summary',
        'snapshot',
        'metadata',
        'trashed_at',
        'purged_by',
        'purged_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'snapshot' => 'array',
        'metadata' => 'array',
        'trashed_at' => 'datetime',
        'purged_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function purgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'purged_by');
    }

    public function scopeActive($query)
    {
        return $query->whereNull('purged_at');
    }

    public function scopePurged($query)
    {
        return $query->whereNotNull('purged_at');
    }

    public function isPurged(): bool
    {
        return $this->purged_at !== null;
    }

    public function getItemTypeLabelAttribute(): string
    {
        return match ($this->item_type) {
            'deposit' => 'Dépôt',
            'withdrawal' => 'Retrait',
            default => ucfirst((string) $this->item_type),
        };
    }

    public function getActionLabelAttribute(): string
    {
        return match ($this->action) {
            'cancelled' => 'Annulé',
            'hidden' => 'Masqué de l’historique',
            default => ucfirst((string) $this->action),
        };
    }
}
