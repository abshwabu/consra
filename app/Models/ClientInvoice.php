<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientInvoice extends Model
{
    use Auditable;
    use BelongsToCompany;
    use HasAttachments;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'project_id',
        'client_id',
        'invoice_number',
        'invoice_date',
        'due_date',
        'is_ipc',
        'ipc_number',
        'measured_percent',
        'gross_amount',
        'retention_percent',
        'retention_amount',
        'advance_recovery_amount',
        'vat_rate',
        'vat_amount',
        'net_receivable',
        'received_amount',
        'currency',
        'exchange_rate',
        'status',
        'journal_entry_id',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'due_date' => 'date',
            'is_ipc' => 'boolean',
            'ipc_number' => 'integer',
            'measured_percent' => 'decimal:2',
            'gross_amount' => 'decimal:2',
            'retention_percent' => 'decimal:2',
            'retention_amount' => 'decimal:2',
            'advance_recovery_amount' => 'decimal:2',
            'vat_rate' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'net_receivable' => 'decimal:2',
            'received_amount' => 'decimal:2',
            'exchange_rate' => 'decimal:6',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ClientInvoice $inv): void {
            $gross = (float) $inv->gross_amount;
            $retention = round($gross * ((float) $inv->retention_percent / 100), 2);
            $advanceRecovery = (float) $inv->advance_recovery_amount;
            $taxable = max(0.0, $gross - $retention - $advanceRecovery);
            $vat = round($taxable * ((float) $inv->vat_rate / 100), 2);

            $inv->retention_amount = $retention;
            $inv->vat_amount = $vat;
            $inv->net_receivable = round($taxable + $vat, 2);
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(ClientReceipt::class);
    }
}
