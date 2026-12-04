<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadPurchaseConversion extends Model
{
    protected $guarded = [];

    protected $casts = [
        'value' => 'decimal:2',
        'occurred_at' => 'datetime',
        'next_attempt_at' => 'datetime',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
