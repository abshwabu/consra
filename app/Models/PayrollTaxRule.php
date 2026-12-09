<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PayrollTaxRule extends Model
{
    use Auditable;
    use BelongsToCompany;
    use SoftDeletes;

    public const ETHIOPIAN_BRACKETS = [
        ['min' => 0, 'max' => 600, 'rate' => 0, 'deduction' => 0],
        ['min' => 600.01, 'max' => 1650, 'rate' => 10, 'deduction' => 60],
        ['min' => 1650.01, 'max' => 3200, 'rate' => 15, 'deduction' => 142.50],
        ['min' => 3200.01, 'max' => 5250, 'rate' => 20, 'deduction' => 302.50],
        ['min' => 5250.01, 'max' => 7800, 'rate' => 25, 'deduction' => 565],
        ['min' => 7800.01, 'max' => 10900, 'rate' => 30, 'deduction' => 955],
        ['min' => 10900.01, 'max' => null, 'rate' => 35, 'deduction' => 1500],
    ];

    protected $fillable = [
        'company_id',
        'name',
        'is_active',
        'employee_pension_percent',
        'employer_pension_percent',
        'overtime_multiplier',
        'brackets',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'employee_pension_percent' => 'decimal:2',
            'employer_pension_percent' => 'decimal:2',
            'overtime_multiplier' => 'decimal:2',
            'brackets' => 'array',
        ];
    }

    public static function seedDefaultEthiopianForCompany(Company $company): self
    {
        return self::withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $company->id, 'name' => 'Ethiopian Income Tax & Pension'],
            [
                'is_active' => true,
                'employee_pension_percent' => 7.00,
                'employer_pension_percent' => 11.00,
                'overtime_multiplier' => 1.50,
                'brackets' => self::ETHIOPIAN_BRACKETS,
            ]
        );
    }

    public static function computeTaxFromSnapshot(float $taxableIncome, array $brackets): float
    {
        foreach ($brackets as $bracket) {
            $min = (float) ($bracket['min'] ?? 0);
            $max = $bracket['max'] !== null ? (float) $bracket['max'] : null;

            if ($taxableIncome >= $min && ($max === null || $taxableIncome <= $max)) {
                $rate = (float) $bracket['rate'] / 100;
                $deduction = (float) ($bracket['deduction'] ?? 0);

                return round(max(0.0, ($taxableIncome * $rate) - $deduction), 2);
            }
        }

        return 0.0;
    }
}
