<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Equipment extends Model
{
    // "equipment" tidak berbentuk jamak di Laravel, jadi nama tabel ditulis eksplisit.
    protected $table = 'equipments';

    protected $fillable = [
        'nama', 'kategori', 'deskripsi', 'harga_sewa_per_hari',
        'stok_total', 'stok_rusak', 'emoji', 'aktif',
    ];

    protected function casts(): array
    {
        return [
            'harga_sewa_per_hari' => 'integer',
            'stok_total' => 'integer',
            'stok_rusak' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function bookingItems(): HasMany
    {
        return $this->hasMany(BookingItem::class);
    }

    /** Unit yang secara fisik layak sewa (belum memperhitungkan pemesanan). */
    public function getStokLayakAttribute(): int
    {
        return max(0, $this->stok_total - $this->stok_rusak);
    }
}
