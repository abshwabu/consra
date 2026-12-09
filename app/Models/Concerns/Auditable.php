<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Auth;

trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model): void {
            static::recordAuditEvent($model, 'created', null, $model->getAttributes());
        });

        static::updated(function (Model $model): void {
            $dirty = $model->getDirty();
            if (empty($dirty)) {
                return;
            }

            // Skip recording an 'updated' event when SoftDeletes::restore() clears deleted_at
            if (array_keys($dirty) === ['deleted_at'] && $dirty['deleted_at'] === null && $model->getOriginal('deleted_at') !== null) {
                return;
            }

            $old = [];
            $new = [];

            foreach ($dirty as $key => $newValue) {
                if (in_array($key, static::getAuditExcludedAttributes($model), true)) {
                    continue;
                }
                $old[$key] = $model->getOriginal($key);
                $new[$key] = $newValue;
            }

            if (empty($new)) {
                return;
            }

            static::recordAuditEvent($model, 'updated', $old, $new);
        });

        static::deleted(function (Model $model): void {
            $event = method_exists($model, 'isForceDeleting') && $model->isForceDeleting()
                ? 'force_deleted'
                : 'deleted';

            static::recordAuditEvent($model, $event, $model->getOriginal(), null);
        });

        if (method_exists(static::class, 'restored')) {
            static::restored(function (Model $model): void {
                static::recordAuditEvent($model, 'restored', null, $model->getAttributes());
            });
        }
    }

    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable')->latest('created_at');
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    protected static function recordAuditEvent(
        Model $model,
        string $event,
        ?array $oldValues,
        ?array $newValues,
    ): void {
        $excluded = static::getAuditExcludedAttributes($model);

        $filter = static function (?array $values) use ($excluded): ?array {
            if ($values === null) {
                return null;
            }

            return array_diff_key($values, array_flip($excluded));
        };

        $companyId = $model->getAttribute('company_id')
            ?? ($model instanceof \App\Models\Company ? $model->getKey() : null)
            ?? app(TenantContext::class)->getCompanyId();

        $request = app()->bound('request') ? request() : null;

        AuditLog::query()->create([
            'company_id' => $companyId,
            'user_id' => Auth::id(),
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'event' => $event,
            'old_values' => $filter($oldValues),
            'new_values' => $filter($newValues),
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'url' => $request?->fullUrl(),
            'created_at' => now(),
        ]);
    }

    /**
     * @return list<string>
     */
    protected static function getAuditExcludedAttributes(Model $model): array
    {
        $default = ['password', 'remember_token', 'updated_at'];

        if (property_exists($model, 'auditExclude') && is_array($model->auditExclude)) {
            return array_values(array_unique(array_merge($default, $model->auditExclude)));
        }

        return $default;
    }
}
