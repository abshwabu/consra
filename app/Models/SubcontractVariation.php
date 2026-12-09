<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubcontractVariation extends Model
{
    protected $fillable = [
        'subcontract_id',
        'variation_number',
        'description',
        'amount_delta',
        'status',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_delta' => 'decimal:2',
            'approved_at' => 'datetime',
        ];
    }

    public function subcontract(): BelongsTo
    {
        return $this->belongsTo(Subcontract::class);
    }
}
