<?php

namespace App\Domain\Messaging\Services;

use App\Domain\Identity\Services\RbacService;
use App\Domain\Security\Services\SafeUrlValidator;
use App\Domain\Settings\Services\TenantSettingsResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Dispatches tenant-scoped SMS (Twilio/Textlocal) and SMTP emails cleanly,
 * recording explicit delivery outcomes or failures in tbl_audit_logs with zero fake success.
 */
final class MessagingService
{
    public function __construct(
        private readonly TenantSettingsResolver $settings,
        private readonly RbacService $rbac,
        private readonly SafeUrlValidator $urlValidator,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function sendSms(int $companyId, int $outletId, int $userId, string $recipient, string $message): array
    {
        $company = DB::table('tbl_companies')->where('id', $companyId)->where('del_status', 'Live')->first();
        if ($company === null) {
            throw new RuntimeException('Company not found.');
        }

        $creds = $this->settings->decryptSecretPayload($company->sms_details ?? null);
        $provider = strtolower((string) ($creds['provider'] ?? match ((int) ($company->sms_service_provider ?? 0)) {
            2 => 'twilio',
            1 => 'textlocal',
            default => '',
        }));

        try {
            if ($provider === 'twilio') {
                $sid = (string) ($creds['account_sid'] ?? '');
                $token = (string) ($creds['auth_token'] ?? '');
                $from = (string) ($creds['from'] ?? '');
                if ($sid === '' || $token === '' || $from === '') {
                    throw new RuntimeException('Twilio SMS credentials are incomplete.');
                }

                $endpoint = $this->urlValidator->assertSafeOutboundUrl(
                    (string) ($creds['endpoint'] ?? "https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json"),
                    ['api.twilio.com']
                );

                $response = Http::withBasicAuth($sid, $token)
                    ->asForm()
                    ->timeout(15)
                    ->post($endpoint, [
                        'From' => $from,
                        'To' => $recipient,
                        'Body' => $message,
                    ]);

                if (! $response->successful()) {
                    throw new RuntimeException("Twilio rejected SMS ({$response->status()}): ".$response->body());
                }

                $result = ['provider' => 'twilio', 'message_id' => (string) $response->json('sid', ''), 'status' => 'sent'];
            } elseif ($provider === 'textlocal') {
                $apiKey = (string) ($creds['api_key'] ?? '');
                $sender = (string) ($creds['sender'] ?? 'ZOLOPOS');
                if ($apiKey === '') {
                    throw new RuntimeException('Textlocal api_key is not configured.');
                }

                $endpoint = $this->urlValidator->assertSafeOutboundUrl(
                    (string) ($creds['endpoint'] ?? 'https://api.textlocal.in/send/'),
                    ['api.textlocal.in']
                );

                $response = Http::asForm()
                    ->timeout(15)
                    ->post($endpoint, [
                        'apikey' => $apiKey,
                        'numbers' => $recipient,
                        'sender' => $sender,
                        'message' => $message,
                    ]);

                if (! $response->successful() || ($response->json('status') === 'failure')) {
                    throw new RuntimeException("Textlocal rejected SMS ({$response->status()}): ".$response->body());
                }

                $result = ['provider' => 'textlocal', 'message_id' => (string) $response->json('batch_id', ''), 'status' => 'sent'];
            } else {
                throw new RuntimeException('No supported SMS provider is configured for this company.');
            }

            $this->rbac->recordAudit($userId, 'sms_sent', json_encode([
                'provider' => $result['provider'],
                'recipient_tail' => substr($recipient, -4),
                'message_id' => $result['message_id'],
            ], JSON_THROW_ON_ERROR), $outletId);

            return $result;
        } catch (\Throwable $e) {
            $this->rbac->recordAudit($userId, 'sms_failed', json_encode([
                'provider' => $provider ?: 'unconfigured',
                'recipient_tail' => substr($recipient, -4),
                'error' => $e->getMessage(),
            ], JSON_THROW_ON_ERROR), $outletId);

            throw new RuntimeException('SMS dispatch failed: '.$e->getMessage(), 0, $e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function sendInvoiceEmail(int $companyId, int $outletId, int $userId, string $toEmail, string $subject, string $bodyText): array
    {
        $company = DB::table('tbl_companies')->where('id', $companyId)->where('del_status', 'Live')->first();
        if ($company === null) {
            throw new RuntimeException('Company not found.');
        }

        $smtp = $this->settings->decryptSecretPayload($company->smtp_details ?? $company->email_settings ?? null);
        $host = (string) ($smtp['host'] ?? '');

        try {
            if ($host !== '' && ($smtp['mailer'] ?? 'smtp') !== 'array') {
                $mailer = Mail::build([
                    'transport' => 'smtp',
                    'host' => $host,
                    'port' => (int) ($smtp['port'] ?? 587),
                    'username' => $smtp['username'] ?? null,
                    'password' => $smtp['password'] ?? null,
                    'encryption' => $smtp['encryption'] ?? null,
                    'from' => [
                        'address' => (string) ($smtp['from_address'] ?? config('mail.from.address')),
                        'name' => (string) ($smtp['from_name'] ?? $company->business_name ?? 'Zolo POS'),
                    ],
                ]);
                $mailer->raw($bodyText, function ($msg) use ($toEmail, $subject): void {
                    $msg->to($toEmail)->subject($subject);
                });
            } elseif ((string) config('mail.default') === 'array' || app()->environment('testing')) {
                Mail::raw($bodyText, function ($msg) use ($toEmail, $subject): void {
                    $msg->to($toEmail)->subject($subject);
                });
            } else {
                throw new RuntimeException('Company SMTP host is not configured.');
            }

            $this->rbac->recordAudit($userId, 'email_sent', json_encode([
                'to' => $toEmail,
                'subject' => $subject,
            ], JSON_THROW_ON_ERROR), $outletId);

            return ['status' => 'sent', 'to' => $toEmail];
        } catch (\Throwable $e) {
            $this->rbac->recordAudit($userId, 'email_failed', json_encode([
                'to' => $toEmail,
                'error' => $e->getMessage(),
            ], JSON_THROW_ON_ERROR), $outletId);

            throw new RuntimeException('Email dispatch failed: '.$e->getMessage(), 0, $e);
        }
    }
}
