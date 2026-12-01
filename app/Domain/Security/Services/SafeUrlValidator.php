<?php

namespace App\Domain\Security\Services;

use Illuminate\Validation\ValidationException;

/**
 * Prevents Server-Side Request Forgery (SSRF) on outbound HTTP calls by enforcing HTTPS,
 * rejecting embedded credentials, blocking loopback/RFC1918/link-local/metadata IPs,
 * and validating optional host allowlists.
 */
final class SafeUrlValidator
{
    /**
     * @param  array<int, string>  $allowedHosts
     */
    public function assertSafeOutboundUrl(string $url, array $allowedHosts = []): string
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            throw ValidationException::withMessages(['url' => ['Malformed URL.']]);
        }

        if (strtolower((string) $parts['scheme']) !== 'https') {
            throw ValidationException::withMessages(['url' => ['Only HTTPS URLs are permitted for outbound requests.']]);
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw ValidationException::withMessages(['url' => ['Embedded credentials in outbound URLs are forbidden.']]);
        }

        $host = strtolower(trim((string) $parts['host'], '[]'));
        if (
            $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
        ) {
            throw ValidationException::withMessages(['url' => ["SSRF guard blocked internal hostname: {$host}."]]);
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $this->assertPublicIp($host);
        } else {
            $resolved = @gethostbynamel($host);
            if (is_array($resolved)) {
                foreach ($resolved as $ip) {
                    $this->assertPublicIp($ip);
                }
            }
        }

        if ($allowedHosts !== []) {
            $normalizedAllowed = array_map('strtolower', $allowedHosts);
            if (! in_array($host, $normalizedAllowed, true)) {
                throw ValidationException::withMessages(['url' => ["Outbound host '{$host}' is not on the allowlist."]]);
            }
        }

        return trim($url);
    }

    private function assertPublicIp(string $ip): void
    {
        $public = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        if ($public === false) {
            throw ValidationException::withMessages(['url' => ["SSRF guard blocked non-public IP address: {$ip}."]]);
        }
    }
}
