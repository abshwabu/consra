<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class ProjectMember extends Pivot
{
    protected $table = 'project_members';

    public $incrementing = true;

    protected $fillable = [
        'project_id',
        'user_id',
        'project_role',
        'allocation_percent',
        'joined_at',
        'left_at',
    ];

    protected function casts(): array
    {
        return [
            'allocation_percent' => 'integer',
            'joined_at' => 'date',
            'left_at' => 'date',
        ];
    }
}
