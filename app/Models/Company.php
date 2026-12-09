<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Company extends Model
{
    use Auditable;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'code',
        'email',
        'phone',
        'address',
        'city',
        'country',
        'tin_number',
        'vat_registration_number',
        'logo_path',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Company $company): void {
            if (empty($company->slug)) {
                $company->slug = Str::slug($company->name) . '-' . Str::lower(Str::random(4));
            }
            if (empty($company->code)) {
                $company->code = strtoupper(Str::substr(preg_replace('/[^A-Za-z0-9]/', '', $company->name) ?: 'CMP', 0, 4))
                    . '-' . random_int(100, 999);
            }
        });

        static::created(function (Company $company): void {
            $company->setting()->firstOrCreate(
                ['company_id' => $company->id],
                [
                    'default_currency' => 'ETB',
                    'supported_currencies' => ['ETB', 'USD', 'EUR'],
                    'fiscal_year_start_month' => 7,
                    'fiscal_year_start_day' => 8,
                    'calendar_display' => 'both',
                    'date_format' => 'Y-m-d',
                    'timezone' => 'Africa/Addis_Ababa',
                ]
            );

            Currency::withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $company->id, 'code' => 'ETB'],
                [
                    'name' => 'Ethiopian Birr',
                    'symbol' => 'ETB',
                    'exchange_rate_to_base' => 1.000000,
                    'decimal_places' => 2,
                    'is_base' => true,
                    'is_active' => true,
                ]
            );

            CostCode::seedDefaultsForCompany($company);
            Account::seedDefaultsForCompany($company);
            PayrollTaxRule::seedDefaultEthiopianForCompany($company);
        });
    }

    public function setting(): HasOne
    {
        return $this->hasOne(CompanySetting::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_user')
            ->withPivot('is_default')
            ->withTimestamps();
    }

    public function primaryUsers(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function currencies(): HasMany
    {
        return $this->hasMany(Currency::class);
    }

    public function taxRates(): HasMany
    {
        return $this->hasMany(TaxRate::class);
    }
}
