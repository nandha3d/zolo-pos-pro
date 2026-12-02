<?php

namespace App\Domain\Identity\Auth;

use App\Domain\Identity\Services\TenantContext;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Resolves authenticated user records prior to TenantOutletContextMiddleware
 * inside an explicit, temporary system scope so general model queries remain fail-closed.
 */
final class ZoloUserProvider extends EloquentUserProvider
{
    public function retrieveById($identifier): ?Authenticatable
    {
        return app(TenantContext::class)->runInSystemScope(
            fn (): ?Authenticatable => parent::retrieveById($identifier)
        );
    }

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token): ?Authenticatable
    {
        return app(TenantContext::class)->runInSystemScope(
            fn (): ?Authenticatable => parent::retrieveByToken($identifier, $token)
        );
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials): ?Authenticatable
    {
        return app(TenantContext::class)->runInSystemScope(
            fn (): ?Authenticatable => parent::retrieveByCredentials($credentials)
        );
    }
}
