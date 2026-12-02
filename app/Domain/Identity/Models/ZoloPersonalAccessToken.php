<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Services\TenantContext;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Resolves Sanctum tokenable principals inside temporary system scope before TenantContext is bound.
 */
class ZoloPersonalAccessToken extends PersonalAccessToken
{
    protected $table = 'personal_access_tokens';

    public function getRelationValue($key): mixed
    {
        if ($key === 'tokenable') {
            return app(TenantContext::class)->runInSystemScope(
                fn (): mixed => parent::getRelationValue($key)
            );
        }

        return parent::getRelationValue($key);
    }
}
