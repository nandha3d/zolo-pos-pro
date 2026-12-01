<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\ZoloUser;
use Illuminate\Support\Facades\Hash;

/**
 * Verifies legacy MD5 passwords and plaintext 4-digit PINs in a narrowly scoped adapter,
 * upgrading credentials to Argon2id on first successful login.
 */
final class LegacyPasswordAdapter
{
    public function hashPassword(string $plain): string
    {
        return Hash::driver('argon2id')->make($plain);
    }

    public function hashPin(string $pin): string
    {
        return Hash::driver('argon2id')->make($pin);
    }

    public function verifyAndUpgradePassword(ZoloUser $user, string $plain): bool
    {
        if ($user->must_reset_password) {
            return false;
        }

        $stored = (string) ($user->password ?? '');
        if ($stored === '') {
            return false;
        }

        if ($user->password_algo === 'argon2id' || str_starts_with($stored, '$argon2') || str_starts_with($stored, '$2y$')) {
            $ok = str_starts_with($stored, '$2y$')
                ? Hash::driver('bcrypt')->check($plain, $stored)
                : Hash::driver('argon2id')->check($plain, $stored);
            if ($ok && $user->password_algo !== 'argon2id') {
                $user->password = $this->hashPassword($plain);
                $user->password_algo = 'argon2id';
                $user->password_rehashed_at = now()->toDateTimeString();
                $user->save();
            }

            return $ok;
        }

        if ($user->password_algo === 'legacy_md5' && preg_match('/^[a-f0-9]{32}$/i', $stored) === 1) {
            if (hash_equals(strtolower($stored), md5($plain))) {
                $user->password = $this->hashPassword($plain);
                $user->password_algo = 'argon2id';
                $user->password_rehashed_at = now()->toDateTimeString();
                $user->save();

                return true;
            }

            return false;
        }

        $user->must_reset_password = true;
        $user->save();

        return false;
    }

    public function verifyAndUpgradePin(ZoloUser $user, string $pin): bool
    {
        if ($user->must_reset_password || $pin === '') {
            return false;
        }

        $hashedPin = (string) ($user->login_pin_hash ?? '');
        if ($hashedPin !== '') {
            return Hash::driver('argon2id')->check($pin, $hashedPin);
        }

        $legacyPin = (string) ($user->login_pin ?? '');
        if ($legacyPin !== '' && hash_equals($legacyPin, $pin)) {
            $user->login_pin_hash = $this->hashPin($pin);
            $user->login_pin = null;
            $user->save();

            return true;
        }

        return false;
    }
}
