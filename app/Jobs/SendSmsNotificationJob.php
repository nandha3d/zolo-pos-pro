<?php

namespace App\Jobs;

use App\Domain\Messaging\Services\MessagingService;
use App\Jobs\Middleware\EstablishTenantContextMiddleware;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class SendSmsNotificationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [5, 30, 120];

    public function __construct(
        public readonly int $companyId,
        public readonly int $outletId,
        public readonly int $userId,
        public readonly string $recipient,
        public readonly string $message,
        public readonly ?string $correlationId = null,
    ) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new EstablishTenantContextMiddleware];
    }

    public function handle(MessagingService $messaging): void
    {
        $messaging->sendSms($this->companyId, $this->outletId, $this->userId, $this->recipient, $this->message);
    }
}
