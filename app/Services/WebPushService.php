<?php

namespace App\Services;

use App\Models\PushSubscription;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

class WebPushService
{
    /**
     * @param  array{title: string, body: string, url?: string, tag?: string}  $payload
     */
    public function sendToTenant(string $tenantId, array $payload): void
    {
        $publicKey = config('seatly.vapid.public_key');
        $privateKey = config('seatly.vapid.private_key');
        $subject = config('seatly.vapid.subject');

        if (! $publicKey || ! $privateKey || ! $subject) {
            Log::warning('Web Push skipped: VAPID keys are not configured.');

            return;
        }

        $subscriptions = PushSubscription::query()
            ->where('tenant_id', $tenantId)
            ->get();

        if ($subscriptions->isEmpty()) {
            return;
        }

        try {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => $subject,
                    'publicKey' => $publicKey,
                    'privateKey' => $privateKey,
                ],
            ]);
        } catch (Throwable $exception) {
            Log::error('Web Push client could not be created.', [
                'error' => $exception->getMessage(),
            ]);

            return;
        }

        $jsonPayload = json_encode($payload, JSON_THROW_ON_ERROR);

        foreach ($subscriptions as $subscription) {
            $webPush->queueNotification(
                Subscription::create([
                    'endpoint' => $subscription->endpoint,
                    'publicKey' => $subscription->public_key,
                    'authToken' => $subscription->auth_token,
                    'contentEncoding' => $subscription->content_encoding,
                ]),
                $jsonPayload,
            );
        }

        foreach ($webPush->flush() as $report) {
            if ($report->isSubscriptionExpired()) {
                PushSubscription::query()
                    ->where('endpoint', $report->getEndpoint())
                    ->delete();

                continue;
            }

            if (! $report->isSuccess()) {
                Log::warning('Web Push delivery failed.', [
                    'endpoint' => $report->getEndpoint(),
                    'reason' => $report->getReason(),
                ]);
            }
        }
    }
}
