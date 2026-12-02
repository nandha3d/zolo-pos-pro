<?php

namespace App\Domain\Platform\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Append-only redacted audit logger for all Platform Control Plane actions.
 */
final class PlatformAuditService
{
    /**
     * @var array<int, string>
     */
    private const SENSITIVE_KEYS = [
        'password',
        'password_hash',
        'pin',
        'token',
        'secret',
        'secret_encrypted',
        'webhook_secret',
        'authorization',
        'cookie',
        'api_key',
        'recovery_code',
        'totp_code',
        'pan',
        'card',
        'cvv',
        'email',
        'phone',
        'full_name',
    ];

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        string $action,
        ?int $actorPlatformUserId,
        ?string $targetType = null,
        string|int|null $targetId = null,
        ?int $companyId = null,
        ?int $representedTenantUserId = null,
        ?array $before = null,
        ?array $after = null,
        ?Request $request = null,
    ): string {
        $eventUuid = (string) Str::uuid();
        $correlationId = $request?->attributes->get('correlation_id');
        if (! is_string($correlationId) || $correlationId === '') {
            $correlationId = (string) Str::uuid();
        }

        DB::table('platform_audit_events')->insert([
            'event_uuid' => $eventUuid,
            'actor_platform_user_id' => $actorPlatformUserId,
            'represented_tenant_user_id' => $representedTenantUserId,
            'company_id' => $companyId,
            'action' => substr($action, 0, 120),
            'target_type' => $targetType !== null ? substr($targetType, 0, 80) : null,
            'target_id' => $targetId !== null ? substr((string) $targetId, 0, 120) : null,
            'before_redacted' => $before !== null ? json_encode($this->redact($before), JSON_UNESCAPED_SLASHES) : null,
            'after_redacted' => $after !== null ? json_encode($this->redact($after), JSON_UNESCAPED_SLASHES) : null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request !== null ? substr((string) ($request->userAgent() ?? ''), 0, 255) : null,
            'correlation_id' => substr($correlationId, 0, 64),
            'occurred_at' => now(),
            'created_at' => now(),
        ]);

        return $eventUuid;
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public function redact(array $data): array
    {
        $sanitized = [];
        foreach ($data as $key => $value) {
            $lowerKey = strtolower((string) $key);
            $isSensitive = false;
            foreach (self::SENSITIVE_KEYS as $needle) {
                if (str_contains($lowerKey, $needle)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
                $sanitized[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $sanitized[$key] = $this->redact($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }
}
