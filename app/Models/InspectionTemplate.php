<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class InspectionTemplate extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'name',
        'category',
        'checklist_items',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'checklist_items' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
