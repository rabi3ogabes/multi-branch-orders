<?php

namespace App\Domain\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Filters TenantOwned models to the signed-in staff member's brands, branches
 * or company.
 * Unrestricted users (HQ of all, customers, drivers, console) pass through.
 *
 * @template TModel of Model
 *
 * @implements Scope<TModel>
 */
final class TenantScope implements Scope
{
    /**
     * @param  Builder<covariant TModel>  $builder
     * @param  TModel  $model
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (! $model instanceof TenantOwned) {
            return;
        }

        [$column, $level] = $model::tenantKey();
        $context = app(TenantContext::class);
        $ids = match ($level) {
            'brand' => $context->brandIds(),
            'company' => $context->companyIds(),
            default => $context->branchIds(),
        };

        if ($ids !== null) {
            $builder->whereIn($model->qualifyColumn($column), $ids);
        }
    }
}
