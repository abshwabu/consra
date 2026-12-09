<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class TransmittalItem extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'transmittal_id',
        'itemable_type',
        'itemable_id',
        'copies',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'copies' => 'integer',
        ];
    }

    public function transmittal(): BelongsTo
    {
        return $this->belongsTo(Transmittal::class);
    }

    public function itemable(): MorphTo
    {
        return $this->morphTo();
    }
}
