<?php

namespace App\Domain\Platform\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * RFC 6238 TOTP & recovery-code service for mandatory Platform Control Plane MFA.
 */
final class PlatformTotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function generateSecret(int $bytes = 20): string
    {
        return $this->base32Encode(random_bytes($bytes));
    }

    public function verifyCode(string $base32Secret, string $code, ?int $timestamp = null, int $window = 1): bool
    {
        $normalized = preg_replace('/\s+/', '', $code) ?? '';
        if (! preg_match('/^\d{6}$/', $normalized)) {
            return false;
        }

        $secretBytes = $this->base32Decode($base32Secret);
        if ($secretBytes === '') {
            return false;
        }

        $ts = $timestamp ?? time();
        $counter = intdiv($ts, 30);

        for ($offset = -$window; $offset <= $window; $offset++) {
            $expected = $this->hotp($secretBytes, $counter + $offset);
            if (hash_equals($expected, $normalized)) {
                return true;
            }
        }

        return false;
    }

    public function computeCurrentCode(string $base32Secret, ?int $timestamp = null): string
    {
        $secretBytes = $this->base32Decode($base32Secret);
        $counter = intdiv($timestamp ?? time(), 30);

        return $this->hotp($secretBytes, $counter);
    }

    /**
     * Provision or replace an active verified TOTP factor and fresh single-use recovery codes.
     *
     * @return array{secret: string, provisioning_uri: string, recovery_codes: array<int, string>}
     */
    public function provisionTotpAndRecoveryCodes(int $platformUserId, string $email): array
    {
        $secret = $this->generateSecret();
        $now = now();

        DB::table('platform_mfa_factors')->insert([
            'platform_user_id' => $platformUserId,
            'type' => 'totp',
            'label' => 'Primary Authenticator',
            'secret_encrypted' => Crypt::encryptString($secret),
            'verified_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $plainCodes = [];
        for ($i = 0; $i < 8; $i++) {
            $plainCodes[] = strtoupper(Str::random(4).'-'.Str::random(4));
        }

        DB::table('platform_recovery_codes')
            ->where('platform_user_id', $platformUserId)
            ->whereNull('used_at')
            ->update(['used_at' => $now]);

        foreach ($plainCodes as $code) {
            DB::table('platform_recovery_codes')->insert([
                'platform_user_id' => $platformUserId,
                'code_hash' => Hash::make($code),
                'created_at' => $now,
            ]);
        }

        $issuer = rawurlencode('Zolo POS Platform');
        $account = rawurlencode($email);
        $uri = "otpauth://totp/{$issuer}:{$account}?secret={$secret}&issuer={$issuer}&digits=6&period=30";

        return [
            'secret' => $secret,
            'provisioning_uri' => $uri,
            'recovery_codes' => $plainCodes,
        ];
    }

    public function verifyUserFactorOrRecoveryCode(int $platformUserId, string $code): bool
    {
        $normalized = trim($code);
        if ($normalized === '') {
            return false;
        }

        $factors = DB::table('platform_mfa_factors')
            ->where('platform_user_id', $platformUserId)
            ->where('type', 'totp')
            ->whereNotNull('verified_at')
            ->whereNull('revoked_at')
            ->get(['id', 'secret_encrypted']);

        foreach ($factors as $factor) {
            try {
                $secret = Crypt::decryptString((string) $factor->secret_encrypted);
            } catch (\Throwable) {
                continue;
            }
            if ($this->verifyCode($secret, $normalized)) {
                DB::table('platform_mfa_factors')
                    ->where('id', $factor->id)
                    ->update(['last_used_at' => now()]);

                return true;
            }
        }

        $recoveryRows = DB::table('platform_recovery_codes')
            ->where('platform_user_id', $platformUserId)
            ->whereNull('used_at')
            ->get(['id', 'code_hash']);

        foreach ($recoveryRows as $row) {
            if (Hash::check(strtoupper($normalized), (string) $row->code_hash)) {
                $affected = DB::table('platform_recovery_codes')
                    ->where('id', $row->id)
                    ->whereNull('used_at')
                    ->update(['used_at' => now()]);

                if ($affected === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    private function hotp(string $secretBytes, int $counter): string
    {
        $binCounter = pack('J', $counter);
        $hash = hash_hmac('sha1', $binCounter, $secretBytes, true);
        $offset = ord($hash[19]) & 0x0F;
        $truncated = (
            ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF)
        );

        return str_pad((string) ($truncated % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private function base32Encode(string $data): string
    {
        $binary = '';
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $binary .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        }

        $out = '';
        $chunks = str_split($binary, 5);
        foreach ($chunks as $chunk) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            $out .= self::BASE32_ALPHABET[bindec($chunk)];
        }

        return $out;
    }

    private function base32Decode(string $base32): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $base32) ?? '');
        if ($clean === '') {
            return '';
        }

        $binary = '';
        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $pos = strpos(self::BASE32_ALPHABET, $clean[$i]);
            if ($pos === false) {
                return '';
            }
            $binary .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($binary, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr((int) bindec($byte));
            }
        }

        return $out;
    }
}
