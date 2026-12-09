<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VendorQuotation extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'rfq_id',
        'vendor_id',
        'quotation_number',
        'quoted_total',
        'delivery_days',
        'notes',
        'is_selected',
    ];

    protected function casts(): array
    {
        return [
            'quoted_total' => 'decimal:2',
            'delivery_days' => 'integer',
            'is_selected' => 'boolean',
        ];
    }

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(VendorQuotationItem::class);
    }
}
