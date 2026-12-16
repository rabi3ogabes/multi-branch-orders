<?php

namespace App\Domain\Tenancy;

/**
 * Adds TenantScope. Use on models that implement TenantOwned.
 * Escape hatch for system code: `Model::withoutGlobalScope(TenantScope::class)`
 * or `app(TenantContext::class)->bypass(fn () => ...)`.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);
    }
}
