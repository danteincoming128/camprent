<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnItem extends Model
{
    protected $fillable = [
        'equipment_return_id', 'booking_item_id', 'equipment_id', 'jumlah_disewa', 'jumlah_kembali',
        'jumlah_baik', 'jumlah_rusak', 'jumlah_hilang', 'kondisi_awal', 'biaya', 'catatan',
    ];

    protected function casts(): array
    {
        return [
            'jumlah_disewa' => 'integer',
            'jumlah_kembali' => 'integer',
            'jumlah_baik' => 'integer',
            'jumlah_rusak' => 'integer',
            'jumlah_hilang' => 'integer',
            'biaya' => 'integer',
        ];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }
}
