<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MobileSyncAction extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'user_id',
        'client_action_id',
        'action_type',
        'entity_type',
        'entity_id',
        'client_timestamp',
        'status',
        'payload',
        'result',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'client_timestamp' => 'datetime',
            'payload' => 'array',
            'result' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
