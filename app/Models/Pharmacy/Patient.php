<?php

namespace App\Models\Pharmacy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Patient extends Model
{
    protected $table = 'pharmacy_patients';

    protected $fillable = [
        'name', 'phone', 'phone_normalized', 'insurer_id', 'member_number', 'notes', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (Patient $patient) {
            $digits = preg_replace('/\D+/', '', (string) ($patient->phone ?? '')) ?: null;
            $patient->phone_normalized = ($digits !== null && $digits !== '') ? $digits : null;
        });
    }

    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?: null;

        return ($digits !== null && $digits !== '') ? $digits : null;
    }

    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Insurer::class, 'insurer_id');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'patient_id');
    }

    public function totalPurchases(): float
    {
        return round((float) $this->sales()->active()->sum('total_amount'), 2);
    }
}
