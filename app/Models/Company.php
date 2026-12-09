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

    public function clients(): HasMany { return $this->hasMany(Client::class); }
    public function workCalendars(): HasMany { return $this->hasMany(WorkCalendar::class); }
    public function projects(): HasMany { return $this->hasMany(Project::class); }
    public function subcontractors(): HasMany { return $this->hasMany(Subcontractor::class); }
    public function crews(): HasMany { return $this->hasMany(Crew::class); }
    public function costCodes(): HasMany { return $this->hasMany(CostCode::class); }
    public function projectBudgets(): HasMany { return $this->hasMany(ProjectBudget::class); }
    public function accounts(): HasMany { return $this->hasMany(Account::class); }
    public function journalEntries(): HasMany { return $this->hasMany(JournalEntry::class); }
    public function vendors(): HasMany { return $this->hasMany(Vendor::class); }
    public function purchaseOrders(): HasMany { return $this->hasMany(PurchaseOrder::class); }
    public function subcontracts(): HasMany { return $this->hasMany(Subcontract::class); }
    public function items(): HasMany { return $this->hasMany(Item::class); }
    public function warehouses(): HasMany { return $this->hasMany(Warehouse::class); }
    public function equipment(): HasMany { return $this->hasMany(Equipment::class); }
    public function employees(): HasMany { return $this->hasMany(Employee::class); }
    public function payrollRuns(): HasMany { return $this->hasMany(PayrollRun::class); }
    public function dailySiteReports(): HasMany { return $this->hasMany(DailySiteReport::class); }
    public function changeOrders(): HasMany { return $this->hasMany(ChangeOrder::class); }
    public function documents(): HasMany { return $this->hasMany(Document::class); }
    public function drawings(): HasMany { return $this->hasMany(Drawing::class); }
    public function projectRisks(): HasMany { return $this->hasMany(ProjectRisk::class); }
    public function approvalWorkflows(): HasMany { return $this->hasMany(ApprovalWorkflow::class); }
    public function approvalRequests(): HasMany { return $this->hasMany(ApprovalRequest::class); }
    public function auditLogs(): HasMany { return $this->hasMany(AuditLog::class); }
    public function dummyExpenses(): HasMany { return $this->hasMany(DummyExpense::class); }
}
