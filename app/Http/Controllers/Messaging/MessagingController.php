<?php

namespace App\Http\Controllers\Messaging;

use App\Domain\Identity\Services\RbacService;
use App\Domain\Identity\Services\TenantContext;
use App\Domain\Messaging\Services\MessagingService;
use App\Http\Controllers\Controller;
use App\Jobs\SendInvoiceEmailJob;
use App\Jobs\SendSmsNotificationJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MessagingController extends Controller
{
    public function __construct(
        private readonly MessagingService $messaging,
        private readonly TenantContext $context,
        private readonly RbacService $rbac,
    ) {}

    public function sendSms(Request $request): JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $this->context->companyId();
        $outletId = (int) $this->context->outletId();

        if (! $this->rbac->hasPermission($user, 'Short_message_service', 'view') && ! $user->isAdmin()) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        $data = $request->validate([
            'type' => ['required', 'in:custom,birthday,anniversary'],
            'message' => ['required', 'string', 'max:320'],
            'recipient' => ['required_if:type,custom', 'nullable', 'string', 'max:50'],
            'queue' => ['nullable', 'boolean'],
        ]);

        $recipients = [];
        if ($data['type'] === 'custom') {
            $recipients[] = (string) $data['recipient'];
        } else {
            $column = $data['type'] === 'birthday' ? 'date_of_birth' : 'date_of_anniversary';
            $today = now()->format('Y-m-d');
            $recipients = DB::table('tbl_customers')
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->where($column, $today)
                ->whereNotNull('phone')
                ->where('phone', '!=', '')
                ->pluck('phone')
                ->all();
        }

        if ($recipients === []) {
            return response()->json(['message' => 'No matching customer recipients found.', 'data' => ['sent' => 0]], 422);
        }

        if (! empty($data['queue'])) {
            foreach ($recipients as $to) {
                SendSmsNotificationJob::dispatch($companyId, $outletId, $user->id, (string) $to, $data['message']);
            }

            return response()->json(['data' => ['queued' => count($recipients)]], 202);
        }

        $results = [];
        foreach ($recipients as $to) {
            try {
                $results[] = $this->messaging->sendSms($companyId, $outletId, $user->id, (string) $to, $data['message']);
            } catch (\Throwable $e) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'data' => ['sent' => count($results), 'failed_recipient' => $to],
                ], 502);
            }
        }

        return response()->json(['data' => ['sent' => count($results), 'results' => $results]]);
    }

    public function sendInvoiceEmail(Request $request): JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $this->context->companyId();
        $outletId = (int) $this->context->outletId();

        if (! $this->rbac->hasPermission($user, 'POS', 'add') && ! $user->isAdmin()) {
            return response()->json(['message' => 'Permission denied.'], 403);
        }

        $data = $request->validate([
            'to_email' => ['required', 'email', 'max:150'],
            'sale_id' => ['nullable', 'integer', 'min:1'],
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:5000'],
            'queue' => ['nullable', 'boolean'],
        ]);

        $subject = (string) ($data['subject'] ?? 'Zolo POS Invoice');
        $body = (string) ($data['body'] ?? '');

        if (! empty($data['sale_id'])) {
            $sale = DB::table('tbl_sales')
                ->where('id', (int) $data['sale_id'])
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->first();
            if ($sale === null) {
                return response()->json(['message' => 'Sale not found for tenant.'], 404);
            }
            $subject = $data['subject'] ?? "Invoice #{$sale->sale_no}";
            $body = $data['body'] ?? "Thank you! Invoice #{$sale->sale_no} Total: {$sale->total_payable}";
        }

        if ($body === '') {
            $body = $subject;
        }

        if (! empty($data['queue'])) {
            SendInvoiceEmailJob::dispatch($companyId, $outletId, $user->id, $data['to_email'], $subject, $body);

            return response()->json(['data' => ['queued' => true, 'to' => $data['to_email']]], 202);
        }

        try {
            $res = $this->messaging->sendInvoiceEmail($companyId, $outletId, $user->id, $data['to_email'], $subject, $body);

            return response()->json(['data' => $res]);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
    }
}
