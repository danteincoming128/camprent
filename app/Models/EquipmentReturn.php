<?php

namespace App\Models;

use App\Enums\ReturnPaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EquipmentReturn extends Model
{
    protected $fillable = [
        'booking_id', 'petugas_id', 'jumlah_sesuai', 'catatan_selisih', 'biaya_tambahan',
        'biaya_dibayar', 'status_bayar', 'catatan', 'dikembalikan_at',
    ];

    protected function casts(): array
    {
        return [
            'jumlah_sesuai' => 'boolean',
            'biaya_tambahan' => 'integer',
            'biaya_dibayar' => 'integer',
            'status_bayar' => ReturnPaymentStatus::class,
            'dikembalikan_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturnItem::class);
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_id');
    }

    public function getSisaBiayaAttribute(): int
    {
        return max(0, $this->biaya_tambahan - $this->biaya_dibayar);
    }
}
