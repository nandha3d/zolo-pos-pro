<?php

namespace App\Domain\Identity\Repositories;

use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Services\LegacyPasswordAdapter;
use App\Domain\Identity\Services\TenantContext;

/**
 * Dedicated narrow repository for pre-context authentication and reset lookups.
 */
final class AuthIdentityRepository
{
    public function __construct(
        private readonly TenantContext $context,
    ) {}

    public function findActiveByEmail(string $email): ?ZoloUser
    {
        return $this->context->runInSystemScope(static function () use ($email): ?ZoloUser {
            /** @var ZoloUser|null */
            return ZoloUser::query()
                ->where('email_address', strtolower(trim($email)))
                ->where('del_status', 'Live')
                ->first();
        });
    }

    public function findActiveByPin(string $pin, LegacyPasswordAdapter $passwords): ?ZoloUser
    {
        return $this->context->runInSystemScope(static function () use ($pin, $passwords): ?ZoloUser {
            $candidates = ZoloUser::query()
                ->where('del_status', 'Live')
                ->where(function ($q) use ($pin): void {
                    $q->whereNotNull('login_pin_hash')
                        ->orWhere('login_pin', $pin);
                })
                ->get();

            foreach ($candidates as $candidate) {
                /** @var ZoloUser $candidate */
                if ($passwords->verifyAndUpgradePin($candidate, $pin)) {
                    return $candidate;
                }
            }

            return null;
        });
    }

    public function saveCredentialsInSystemScope(ZoloUser $user): void
    {
        $this->context->runInSystemScope(static function () use ($user): void {
            $user->save();
        });
    }
}
