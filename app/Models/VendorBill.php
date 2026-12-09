<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class VendorBill extends Model
{
    use Auditable;
    use BelongsToCompany;
    use HasAttachments;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'project_id',
        'cost_code_id',
        'subcontractor_id',
        'vendor_name',
        'bill_number',
        'bill_date',
        'due_date',
        'currency',
        'exchange_rate',
        'subtotal',
        'vat_rate',
        'vat_amount',
        'withholding_rate',
        'withholding_amount',
        'total_amount',
        'net_payable',
        'paid_amount',
        'status',
        'journal_entry_id',
    ];

    protected function casts(): array
    {
        return [
            'bill_date' => 'date',
            'due_date' => 'date',
            'exchange_rate' => 'decimal:6',
            'subtotal' => 'decimal:2',
            'vat_rate' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'withholding_rate' => 'decimal:2',
            'withholding_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'net_payable' => 'decimal:2',
            'paid_amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (VendorBill $bill): void {
            $sub = (float) $bill->subtotal;
            $vat = round($sub * ((float) $bill->vat_rate / 100), 2);
            $wht = round($sub * ((float) $bill->withholding_rate / 100), 2);
            $bill->vat_amount = $vat;
            $bill->withholding_amount = $wht;
            $bill->total_amount = round($sub + $vat, 2);
            $bill->net_payable = round($bill->total_amount - $wht, 2);
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function costCode(): BelongsTo
    {
        return $this->belongsTo(CostCode::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(VendorPayment::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
