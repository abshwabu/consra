<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ToolboxTalk extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'project_id',
        'conducted_by',
        'talk_date',
        'topic',
        'attendees_count',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'talk_date' => 'date',
            'attendees_count' => 'integer',
        ];
    }
}
