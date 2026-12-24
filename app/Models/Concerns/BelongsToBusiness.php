<?php

namespace App\Models\Concerns;

use App\Models\Business;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Applies tenant isolation to a model that owns a business_id column.
 *
 * - Queries are limited to the current tenant when one is active.
 * - New rows get business_id from the server-side TenantContext.
 * - business_id can never be changed after creation.
 */
trait BelongsToBusiness
{
    public static function bootBelongsToBusiness(): void
    {
        static::addGlobalScope('business', function (Builder $builder) {
            $context = app(TenantContext::class);

            if ($context->businessId() !== null) {
                $builder->where(
                    $builder->getModel()->qualifyColumn('business_id'),
                    $context->businessId()
                );
            }
        });

        static::creating(function (Model $model) {
            if (empty($model->business_id)) {
                $context = app(TenantContext::class);

                if ($context->businessId() !== null) {
                    $model->business_id = $context->businessId();
                }
            }
        });

        static::updating(function (Model $model) {
            if ($model->isDirty('business_id')) {
                throw new \RuntimeException('The tenant of a record cannot be changed.');
            }
        });
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
