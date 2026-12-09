<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientReceipt extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'client_invoice_id',
        'bank_account_id',
        'receipt_number',
        'receipt_date',
        'amount',
        'currency',
        'exchange_rate',
        'fx_gain_loss',
        'journal_entry_id',
    ];

    protected function casts(): array
    {
        return [
            'receipt_date' => 'date',
            'amount' => 'decimal:2',
            'exchange_rate' => 'decimal:6',
            'fx_gain_loss' => 'decimal:2',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(ClientInvoice::class, 'client_invoice_id');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }
}
