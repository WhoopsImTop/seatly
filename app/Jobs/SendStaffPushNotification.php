<?php

namespace App\Jobs;

use App\Services\WebPushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendStaffPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [1, 5, 10];

    /**
     * @param  array{title: string, body: string, url?: string, tag?: string}  $payload
     */
    public function __construct(
        public string $tenantId,
        public array $payload,
    ) {}

    public function handle(WebPushService $webPushService): void
    {
        $webPushService->sendToTenant($this->tenantId, $this->payload);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Staff push notification job failed.', [
            'tenant_id' => $this->tenantId,
            'payload' => $this->payload,
            'error' => $exception?->getMessage(),
        ]);
    }
}
