<?php
// app/Models/Order.php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'cashier_id',
        'consultation_id',
        'created_by',
        'order_number',
        'subtotal',
        'tax',
        'shipping',
        'discount',
        'total',
        'total_pv',
        'status',
        'payment_status',
        'payment_method',
        'source',          
        'shipping_address',
        'billing_address',
        'metadata',
        'paid_at',
        'cancelled_at',
        'cancelled_by',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'tax' => 'decimal:2',
        'shipping' => 'decimal:2',
        'discount' => 'decimal:2',
        'total' => 'decimal:2',
        'paid_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'metadata' => 'array',
    ];

    protected $appends = ['cashier_name', 'cashier_id_from_metadata'];

    // ============================================================
    // BOOTED - TRIGGERS AUTOMATIQUES
    // ============================================================

    protected static function booted(): void
    {
        // PV / team_pv / grades : OrderObserver + CommissionDistributor (évite double dispatch)
    }

    // ============================================================
    // RELATIONS
    // ============================================================

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function pharmacySale()
    {
        return $this->hasOne(\App\Models\Pharmacy\Sale::class);
    }

    public function commissions()
    {
        return $this->hasMany(Commission::class);
    }

    /**
     * ✅ Relation avec le caissier
     */
    public function cashier()
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function consultation()
    {
        return $this->belongsTo(Consultation::class);
    }

    /**
     * ✅ Relation avec le créateur de la commande
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // ============================================================
    // SCOPES
    // ============================================================

    public function scopePos($query)
    {
        return $query->where('source', 'pos');
    }

    public function scopeMlm($query)
    {
        return $query->where('source', 'mlm');
    }

    /**
     * Commandes du membre : ses achats + ventes POS où son code a été utilisé (parrain).
     */
    public function scopeForMember($query, User|int $user)
    {
        $userId = $user instanceof User ? (int) $user->id : (int) $user;

        return $query->where(function ($q) use ($userId) {
            $q->where('user_id', $userId)
                ->orWhere(function ($pos) use ($userId) {
                    $pos->where('source', 'pos')
                        ->where(function ($meta) use ($userId) {
                            $meta->where('metadata->sponsor_id', $userId)
                                ->orWhere('metadata->sponsor_id', (string) $userId);
                        });
                });
        });
    }

    public function isSponsoredPosFor(User|int $user): bool
    {
        $userId = $user instanceof User ? (int) $user->id : (int) $user;

        return $this->source === 'pos'
            && (int) data_get($this->metadata, 'sponsor_id') === $userId
            && (int) $this->user_id !== $userId;
    }

    public function isAccessibleBy(User $user): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        if ((int) $this->user_id === (int) $user->id) {
            return true;
        }

        return $this->isSponsoredPosFor($user);
    }

    /**
     * Parrain affiché sur facture : metadata.sponsor_id (id user), sinon users.parrain_id.
     */
    public function resolveInvoiceSponsor(): ?User
    {
        $metaSponsorId = data_get($this->metadata, 'sponsor_id');
        if ($metaSponsorId) {
            $fromMeta = User::find($metaSponsorId);
            if ($fromMeta) {
                return $fromMeta;
            }
        }

        $this->loadMissing('user.parrain');

        return $this->user?->parrain;
    }

    public function isMembershipOrder(): bool
    {
        return ($this->source ?? '') === 'membership'
            || (bool) data_get($this->metadata, 'is_membership');
    }

    public function scopeMembershipOrders($query)
    {
        return $query->where(function ($q) {
            $q->where('source', 'membership')
                ->orWhere('metadata->is_membership', true);
        });
    }

    public function scopeProductSales($query)
    {
        return $query->where('source', 'pos')
            ->where(function ($q) {
                $q->whereNull('metadata->is_membership')
                    ->orWhere('metadata->is_membership', false)
                    ->orWhere('metadata->is_membership', 0);
            });
    }

    public function scopeForCashier($query, int $cashierId)
    {
        return $query->where(function ($q) use ($cashierId) {
            $q->where('cashier_id', $cashierId)
                ->orWhere(function ($legacy) use ($cashierId) {
                    $legacy->where(function ($missing) {
                        $missing->whereNull('cashier_id')->orWhere('cashier_id', 0);
                    })->where('metadata->cashier_id', $cashierId);
                });
        });
    }

    public function scopeNonMembershipOrders($query)
    {
        return $query->where(function ($q) {
            $q->where(function ($source) {
                $source->whereNull('source')
                    ->orWhere('source', '!=', 'membership');
            })->where(function ($meta) {
                $meta->whereNull('metadata->is_membership')
                    ->orWhere('metadata->is_membership', false)
                    ->orWhere('metadata->is_membership', 0);
            });
        });
    }

    public static function cashierPartyLabel(?User $user): string
    {
        if (! $user) {
            return '—';
        }

        $name = trim((string) $user->name);
        $code = trim((string) ($user->sponsor_id ?? ''));

        if ($code !== '' && $name !== '') {
            return $code.' : '.$name;
        }

        return $name !== '' ? $name : '—';
    }

    /**
     * Patient / acheteur d’une vente produit : patient pharmacie, consultation, puis client POS.
     */
    public function cashierPatientName(): string
    {
        $this->loadMissing(['user']);

        if (\Illuminate\Support\Facades\Schema::hasTable('pharmacy_sales')) {
            $this->loadMissing(['pharmacySale.patient']);
            $patientName = trim((string) ($this->pharmacySale?->patient?->name ?? ''));
            if ($patientName !== '') {
                return $patientName;
            }

            $customerName = trim((string) ($this->pharmacySale?->customer_name ?? ''));
            if ($customerName !== '' && ! in_array(mb_strtolower($customerName), ['client comptoir', 'n/a'], true)) {
                return $customerName;
            }
        }

        if ($this->consultation_id && \Illuminate\Support\Facades\Schema::hasTable('consultations')) {
            $this->loadMissing(['consultation']);
            $consultationName = trim((string) ($this->consultation?->nom_complet ?? ''));
            if ($consultationName !== '') {
                return $consultationName;
            }
        }

        $userName = trim((string) ($this->user?->name ?? ''));

        return $userName !== '' ? $userName : '—';
    }

    /**
     * Membre MLM d’une vente produit : metadata.sponsor_id, sinon le client s’il est membre.
     */
    public function cashierSaleMember($sponsorsById = null): ?User
    {
        $metaSponsorId = data_get($this->metadata, 'sponsor_id');
        if ($metaSponsorId) {
            if ($sponsorsById instanceof \Illuminate\Support\Collection && $sponsorsById->has($metaSponsorId)) {
                return $sponsorsById->get($metaSponsorId);
            }

            $fromMeta = User::query()->find($metaSponsorId);
            if ($fromMeta) {
                return $fromMeta;
            }
        }

        $this->loadMissing('user.parrain');

        if ($this->user && $this->user->user_type === 'member') {
            return $this->user;
        }

        return $this->user?->parrain;
    }

    public function cashierAdhesionMember(): ?User
    {
        $this->loadMissing('user');

        return $this->user;
    }

    public function cashierAdhesionParrain($sponsorsById = null): ?User
    {
        $metaSponsorId = data_get($this->metadata, 'sponsor_id');
        if ($metaSponsorId) {
            if ($sponsorsById instanceof \Illuminate\Support\Collection && $sponsorsById->has($metaSponsorId)) {
                return $sponsorsById->get($metaSponsorId);
            }

            $fromMeta = User::query()->find($metaSponsorId);
            if ($fromMeta) {
                return $fromMeta;
            }
        }

        $this->loadMissing('user.parrain');

        return $this->user?->parrain;
    }

    // ============================================================
    // ACCESSEURS
    // ============================================================

    public function getStatusLabelAttribute()
    {
        $labels = [
            'pending' => 'Pending',
            'processing' => 'Processing',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
        ];
        return $labels[$this->status] ?? ucfirst($this->status);
    }

    public function getPaymentStatusLabelAttribute()
    {
        $labels = [
            'pending' => 'Pending',
            'completed' => 'Paid',
            'failed' => 'Failed',
        ];
        return $labels[$this->payment_status] ?? ucfirst($this->payment_status);
    }

    /**
     * ✅ Accesseur pour récupérer l'ID du caissier depuis le metadata
     */
    public function getCashierIdFromMetadataAttribute()
    {
        if ($this->metadata && isset($this->metadata['cashier_id'])) {
            return $this->metadata['cashier_id'];
        }
        return null;
    }

    /**
     * ✅ Accesseur pour obtenir le nom du caissier
     */
    public function getCashierNameAttribute()
    {
        // 1. Vérifier dans le metadata (pour les commandes POS)
        if ($this->metadata && isset($this->metadata['cashier_id'])) {
            $cashierId = $this->metadata['cashier_id'];
            $cashier = User::find($cashierId);
            if ($cashier) {
                return $cashier->name;
            }
        }
        
        // 2. Vérifier si cashier_id est défini
        if ($this->cashier_id && $this->cashier) {
            return $this->cashier->name;
        }
        
        // 3. Vérifier si created_by est défini
        if ($this->created_by && $this->creator) {
            return $this->creator->name;
        }
        
        // 4. Vérifier si l'utilisateur est un caissier
        if ($this->user && $this->user->hasRole('cashier')) {
            return $this->user->name;
        }
        
        // 5. Sinon, retourner "Système"
        return 'Système';
    }

    public function getTotalPVAttribute(): int
    {
        return $this->items()->sum('pv_value') ?? 0;
    }

    public function getTotalBVAttribute(): int
    {
        return $this->items()->sum('bv_value') ?? 0;
    }

    public function getFormattedSubtotalAttribute()
    {
        return '$' . number_format($this->subtotal, 2);
    }

    public function getFormattedTotalAttribute()
    {
        return '$' . number_format($this->total, 2);
    }

    // ✅ SOURCE LABEL
    public function getSourceLabelAttribute()
    {
        $labels = [
            'mlm' => ' Site MLM',
            'pos' => ' Guichet POS',
        ];
        return $labels[$this->source] ?? ucfirst($this->source);
    }

    // ============================================================
    // MÉTHODES UTILITAIRES
    // ============================================================

    public function isPaid()
    {
        return $this->payment_status === 'completed';
    }

    public function isCompleted()
    {
        return $this->status === 'completed';
    }

    public function isPending()
    {
        return $this->status === 'pending';
    }

    public function isPos()
    {
        return $this->source === 'pos';
    }

    public function isMlm()
    {
        return $this->source === 'mlm';
    }

    public function updateUserPV(): void
    {
        if ($this->user_id) {
            $user = User::find($this->user_id);
            if ($user) {
                $user->updateMonthlyPV();
                $user->updateTeamPV();
                $user->updateAllAncestors();
                $user->calculateAndUpdateRank();
            }
        }
    }
}