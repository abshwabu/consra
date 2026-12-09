<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vendor extends Model
{
    use Auditable;
    use BelongsToCompany;
    use HasAttachments;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'category',
        'contact_person',
        'phone',
        'email',
        'address',
        'tin_number',
        'license_number',
        'license_expiry',
        'rating',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'license_expiry' => 'date',
            'rating' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function performances(): MorphMany
    {
        return $this->morphMany(VendorPerformance::class, 'vendor')->latest('evaluated_at');
    }
}
