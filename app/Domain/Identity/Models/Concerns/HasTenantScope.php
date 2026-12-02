<?php

namespace App\Domain\Identity\Models\Concerns;

use App\Domain\Identity\Services\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Enforces fail-closed company scoping on multi-tenant models.
 * Queries without an active TenantContext return zero rows unless executed inside explicit system scope.
 */
trait HasTenantScope
{
    public static function bootHasTenantScope(): void
    {
        static::addGlobalScope('tenant_company', function (Builder $builder): void {
            /** @var TenantContext $context */
            $context = app(TenantContext::class);
            if ($context->isSystemScope()) {
                return;
            }

            $companyId = $context->companyId();
            if ($companyId === null || $companyId <= 0) {
                $builder->whereRaw('1 = 0');

                return;
            }

            $table = $builder->getModel()->getTable();
            $builder->where("{$table}.company_id", $companyId);
        });

        static::creating(function (Model $model): void {
            /** @var TenantContext $context */
            $context = app(TenantContext::class);
            if ($context->isSystemScope()) {
                return;
            }

            $companyId = $context->requireCompanyId();
            $current = $model->getAttribute('company_id');
            if ($current === null || (int) $current === 0) {
                $model->setAttribute('company_id', $companyId);

                return;
            }

            if ((int) $current !== $companyId) {
                throw new AuthorizationException('Cross-tenant model creation denied.');
            }
        });

        static::updating(function (Model $model): void {
            /** @var TenantContext $context */
            $context = app(TenantContext::class);
            if ($context->isSystemScope()) {
                return;
            }

            $companyId = $context->requireCompanyId();
            $originalCompanyId = (int) ($model->getRawOriginal('company_id') ?? $model->getAttribute('company_id') ?? 0);
            $newCompanyId = (int) ($model->getAttribute('company_id') ?? 0);

            if ($originalCompanyId !== $companyId || $newCompanyId !== $companyId) {
                throw new AuthorizationException('Cross-tenant model modification denied.');
            }
        });

        static::deleting(function (Model $model): void {
            /** @var TenantContext $context */
            $context = app(TenantContext::class);
            if ($context->isSystemScope()) {
                return;
            }

            $companyId = $context->requireCompanyId();
            $originalCompanyId = (int) ($model->getRawOriginal('company_id') ?? $model->getAttribute('company_id') ?? 0);

            if ($originalCompanyId !== $companyId) {
                throw new AuthorizationException('Cross-tenant model deletion denied.');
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
}
