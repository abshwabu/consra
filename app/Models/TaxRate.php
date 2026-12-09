<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TaxRate extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'name',
        'code',
        'rate',
        'type',
        'is_compound',
        'is_default',
        'is_active',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:4',
            'is_compound' => 'boolean',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function calculateTax(float $amount): float
    {
        return round($amount * ((float) $this->rate / 100), 2);
    }
}
