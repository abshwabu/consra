<?php

namespace App\Models;

use App\Contracts\Approvable;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasApprovals;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\HasComments;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DummyExpense extends Model implements Approvable
{
    use Auditable;
    use BelongsToCompany;
    use HasApprovals;
    use HasAttachments;
    use HasComments;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'requested_by',
        'reference_number',
        'title',
        'description',
        'amount',
        'currency',
        'expense_date',
        'approval_status',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expense_date' => 'date',
            'approved_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
