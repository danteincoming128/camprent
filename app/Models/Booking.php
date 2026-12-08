<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    protected $fillable = [
        'kode_booking', 'nama_pelanggan', 'no_hp', 'email', 'catatan',
        'tanggal_ambil', 'tanggal_kembali', 'lama_sewa', 'total_biaya', 'dp',
        'total_dibayar', 'status', 'sumber', 'dibuat_oleh', 'alasan_batal', 'dibatalkan_at',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_ambil' => 'date',
            'tanggal_kembali' => 'date',
            'lama_sewa' => 'integer',
            'total_biaya' => 'integer',
            'dp' => 'integer',
            'total_dibayar' => 'integer',
            'status' => BookingStatus::class,
            'dibatalkan_at' => 'datetime',
        ];
    }

    /** Route model binding memakai kode booking (pelanggan dikenali lewat kode). */
    public function getRouteKeyName(): string
    {
        return 'kode_booking';
    }

    public function items(): HasMany
    {
        return $this->hasMany(BookingItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function pickup(): HasOne
    {
        return $this->hasOne(Pickup::class);
    }

    public function equipmentReturn(): HasOne
    {
        return $this->hasOne(EquipmentReturn::class);
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function getSisaTagihanAttribute(): int
    {
        return max(0, $this->total_biaya - $this->total_dibayar);
    }

    public function getNoHpSamarAttribute(): string
    {
        $hp = preg_replace('/\D/', '', (string) $this->no_hp);

        return strlen($hp) > 6 ? substr($hp, 0, 4).str_repeat('•', strlen($hp) - 7).substr($hp, -3) : $hp;
    }

    public function pembayaranMenungguVerifikasi()
    {
        return $this->payments->firstWhere('status', PaymentStatus::MENUNGGU_VERIFIKASI);
    }

    public function isStatus(BookingStatus ...$statuses): bool
    {
        return in_array($this->status, $statuses, true);
    }

    public function ringkasanItem(): string
    {
        return $this->items->map(fn (BookingItem $i) => $i->jumlah.'× '.$i->equipment?->nama)->implode(', ');
    }
}
