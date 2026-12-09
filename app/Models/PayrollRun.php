<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PayrollRun extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'run_number',
        'period_name',
        'period_start',
        'period_end',
        'pay_date',
        'tax_rule_snapshot',
        'total_gross',
        'total_income_tax',
        'total_employee_pension',
        'total_employer_pension',
        'total_deductions',
        'total_net_pay',
        'status',
        'journal_entry_id',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'pay_date' => 'date',
            'tax_rule_snapshot' => 'array',
            'total_gross' => 'decimal:2',
            'total_income_tax' => 'decimal:2',
            'total_employee_pension' => 'decimal:2',
            'total_employer_pension' => 'decimal:2',
            'total_deductions' => 'decimal:2',
            'total_net_pay' => 'decimal:2',
        ];
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
