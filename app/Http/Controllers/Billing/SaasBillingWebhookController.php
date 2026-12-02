<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Services\SaasBillingWebhookService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Handles isolated platform SaaS subscription webhooks (separate from merchant POS webhooks).
 */
final class SaasBillingWebhookController extends Controller
{
    public function __construct(
        private readonly SaasBillingWebhookService $service,
    ) {}

    public function handle(Request $request, string $provider): JsonResponse
    {
        try {
            $result = $this->service->handle(strtolower($provider), $request);

            return response()->json(['received' => true, 'result' => $result]);
        } catch (RuntimeException $e) {
            $code = in_array((int) $e->getCode(), [400, 401, 404, 422, 503], true) ? (int) $e->getCode() : 422;

            return response()->json(['message' => $e->getMessage()], $code);
        }
    }
}
