<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PermitToWork extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    protected $table = 'permits_to_work';

    protected $fillable = [
        'company_id',
        'project_id',
        'permit_number',
        'work_type',
        'valid_from',
        'valid_until',
        'issued_to',
        'approved_by',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
        ];
    }
}
