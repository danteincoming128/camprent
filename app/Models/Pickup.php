<?php

namespace App\Models;

use App\Enums\PickupStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pickup extends Model
{
    protected $fillable = [
        'booking_id', 'status', 'jadwal_ulang', 'masalah', 'pelanggan_diperiksa',
        'diserahkan_at', 'petugas_id', 'catatan',
    ];

    protected function casts(): array
    {
        return [
            'status' => PickupStatus::class,
            'jadwal_ulang' => 'datetime',
            'masalah' => 'array',
            'pelanggan_diperiksa' => 'boolean',
            'diserahkan_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PickupItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PickupEvent::class)->orderBy('id');
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_id');
    }
}
