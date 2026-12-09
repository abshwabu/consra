<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PpeCheck extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'project_id',
        'checked_by',
        'check_date',
        'compliant_count',
        'non_compliant_count',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'check_date' => 'date',
            'compliant_count' => 'integer',
            'non_compliant_count' => 'integer',
        ];
    }
}
