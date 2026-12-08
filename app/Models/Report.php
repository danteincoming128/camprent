<?php

namespace App\Models;

use App\Enums\ReportStatus;
use App\Enums\ReportType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Report extends Model
{
    protected $fillable = [
        'jenis', 'periode_mulai', 'periode_selesai', 'ringkasan', 'catatan',
        'status', 'dibuat_oleh', 'diserahkan_at', 'dibaca_at',
    ];

    protected function casts(): array
    {
        return [
            'jenis' => ReportType::class,
            'status' => ReportStatus::class,
            'periode_mulai' => 'date',
            'periode_selesai' => 'date',
            'ringkasan' => 'array',
            'diserahkan_at' => 'datetime',
            'dibaca_at' => 'datetime',
        ];
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }
}
