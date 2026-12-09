<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Account extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    public const DEFAULTS = [
        ['code' => '1010', 'name' => 'Cash & Bank', 'type' => 'asset', 'normal_balance' => 'debit'],
        ['code' => '1020', 'name' => 'Petty Cash', 'type' => 'asset', 'normal_balance' => 'debit'],
        ['code' => '1100', 'name' => 'Accounts Receivable', 'type' => 'asset', 'normal_balance' => 'debit', 'is_control_account' => true],
        ['code' => '1110', 'name' => 'Retention Receivable', 'type' => 'asset', 'normal_balance' => 'debit'],
        ['code' => '1120', 'name' => 'Unbilled Work in Progress', 'type' => 'asset', 'normal_balance' => 'debit'],
        ['code' => '1130', 'name' => 'VAT Input Receivable', 'type' => 'asset', 'normal_balance' => 'debit'],
        ['code' => '2000', 'name' => 'Accounts Payable', 'type' => 'liability', 'normal_balance' => 'credit', 'is_control_account' => true],
        ['code' => '2010', 'name' => 'Retention Payable', 'type' => 'liability', 'normal_balance' => 'credit'],
        ['code' => '2020', 'name' => 'Advance from Clients', 'type' => 'liability', 'normal_balance' => 'credit'],
        ['code' => '2100', 'name' => 'VAT Output Payable', 'type' => 'liability', 'normal_balance' => 'credit'],
        ['code' => '2110', 'name' => 'Withholding Tax Payable', 'type' => 'liability', 'normal_balance' => 'credit'],
        ['code' => '3000', 'name' => 'Share Capital & Retained Earnings', 'type' => 'equity', 'normal_balance' => 'credit'],
        ['code' => '4000', 'name' => 'Contract Revenue', 'type' => 'revenue', 'normal_balance' => 'credit'],
        ['code' => '4900', 'name' => 'Foreign Exchange Gain/Loss', 'type' => 'revenue', 'normal_balance' => 'credit'],
        ['code' => '5000', 'name' => 'Construction Direct Costs', 'type' => 'expense', 'normal_balance' => 'debit'],
        ['code' => '5100', 'name' => 'Project Overhead Costs', 'type' => 'expense', 'normal_balance' => 'debit'],
    ];

    protected $fillable = [
        'company_id',
        'parent_id',
        'code',
        'name',
        'type',
        'normal_balance',
        'is_control_account',
        'currency',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_control_account' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function journalLines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public static function seedDefaultsForCompany(Company $company): void
    {
        foreach (self::DEFAULTS as $item) {
            self::withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $company->id, 'code' => $item['code']],
                [
                    'name' => $item['name'],
                    'type' => $item['type'],
                    'normal_balance' => $item['normal_balance'],
                    'is_control_account' => $item['is_control_account'] ?? false,
                    'currency' => 'ETB',
                    'is_active' => true,
                ]
            );
        }
    }
}
