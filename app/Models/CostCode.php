<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CostCode extends Model
{
    use Auditable;
    use BelongsToCompany;
    use HasFactory;
    use SoftDeletes;

    public const DEFAULT_CATEGORIES = [
        ['code' => '01-LAB', 'name' => 'Labor', 'category' => 'labor'],
        ['code' => '02-MAT', 'name' => 'Materials', 'category' => 'materials'],
        ['code' => '03-EQP', 'name' => 'Equipment', 'category' => 'equipment'],
        ['code' => '04-SUB', 'name' => 'Subcontract', 'category' => 'subcontract'],
        ['code' => '05-OVH', 'name' => 'Overhead', 'category' => 'overhead'],
    ];

    protected $fillable = [
        'company_id',
        'parent_id',
        'code',
        'name',
        'category',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public static function seedDefaultsForCompany(Company $company): void
    {
        foreach (self::DEFAULT_CATEGORIES as $item) {
            self::withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $company->id, 'code' => $item['code']],
                [
                    'name' => $item['name'],
                    'category' => $item['category'],
                    'is_active' => true,
                ]
            );
        }
    }
}
