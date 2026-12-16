<?php

namespace App\Domain\Tenancy;

/**
 * A model whose rows belong to a brand or a branch. TenantScope uses this to
 * filter queries to what the signed-in staff member may see.
 */
interface TenantOwned
{
    /**
     * @return array{0: string, 1: 'brand'|'branch'} [column, level]
     */
    public static function tenantKey(): array;
}
