<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SubcontractorCertificate extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'subcontract_id',
        'project_id',
        'certificate_number',
        'certificate_date',
        'measured_percent',
        'gross_amount',
        'retention_amount',
        'previous_certified_amount',
        'net_payable',
        'status',
        'vendor_bill_id',
    ];

    protected function casts(): array
    {
        return [
            'certificate_date' => 'date',
            'measured_percent' => 'decimal:2',
            'gross_amount' => 'decimal:2',
            'retention_amount' => 'decimal:2',
            'previous_certified_amount' => 'decimal:2',
            'net_payable' => 'decimal:2',
        ];
    }

    public function subcontract(): BelongsTo
    {
        return $this->belongsTo(Subcontract::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function vendorBill(): BelongsTo
    {
        return $this->belongsTo(VendorBill::class);
    }
}
