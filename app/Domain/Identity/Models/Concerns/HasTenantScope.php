<?php

namespace App\Domain\Identity\Models\Concerns;

use App\Domain\Identity\Services\TenantContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * Enforces mandatory company scoping on multi-tenant models whenever TenantContext is active.
 */
trait HasTenantScope
{
    public static function bootHasTenantScope(): void
    {
        static::addGlobalScope('tenant_company', function (Builder $builder): void {
            /** @var TenantContext $context */
            $context = app(TenantContext::class);
            if ($context->companyId() !== null && ! $context->isSuperAdmin()) {
                $table = $builder->getModel()->getTable();
                $builder->where("{$table}.company_id", $context->companyId());
            }
        });
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeLive(Builder $query): Builder
    {
        $table = $this->getTable();

        return $query->where("{$table}.del_status", 'Live');
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForCompany(Builder $query, int $companyId): Builder
    {
        $table = $this->getTable();

        return $query->withoutGlobalScope('tenant_company')->where("{$table}.company_id", $companyId);
    }
}
