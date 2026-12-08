<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PickupEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['pickup_id', 'node', 'tipe', 'keterangan', 'user_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
