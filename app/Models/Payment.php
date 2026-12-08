<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'booking_id', 'equipment_return_id', 'jenis', 'metode', 'nominal_tagihan', 'nominal_dibayar',
        'status', 'qris_token', 'expires_at', 'paid_at', 'dikonfirmasi_oleh', 'catatan', 'user_id',
    ];

    protected function casts(): array
    {
        return [
            'jenis' => PaymentType::class,
            'metode' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'nominal_tagihan' => 'integer',
            'nominal_dibayar' => 'integer',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function equipmentReturn(): BelongsTo
    {
        return $this->belongsTo(EquipmentReturn::class);
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isExpired(): bool
    {
        return $this->status === PaymentStatus::MENUNGGU
            && $this->expires_at !== null
            && $this->expires_at->isPast();
    }

    public function sisaDetik(): int
    {
        if ($this->status !== PaymentStatus::MENUNGGU || $this->expires_at === null) {
            return 0;
        }

        return max(0, (int) now()->diffInSeconds($this->expires_at, false));
    }
}
