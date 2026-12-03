<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Services\FcmClient;
use App\Services\FcmSendResult;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class FcmChannel
{
    public function __construct(private readonly FcmClient $fcm) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $this->fcm->isConfigured() || ! ($notifiable instanceof User) || ! $notifiable->is_active) {
            return;
        }

        if (! method_exists($notification, 'toFcm')) {
            return;
        }

        $devices = $notifiable->deviceTokens()->get();
        if ($devices->isEmpty()) {
            return;
        }

        /** @var array{title: string, body: string, data?: array<string, mixed>, click_url?: ?string} $payload */
        $payload = $notification->toFcm($notifiable);

        $sentCount = 0;
        $retryableFailure = null;

        foreach ($devices as $device) {
            $result = $this->fcm->send(
                token: $device->token,
                title: $payload['title'],
                body: $payload['body'],
                data: $payload['data'] ?? [],
                clickUrl: $payload['click_url'] ?? null,
            );

            if ($result->isSent()) {
                $sentCount++;

                continue;
            }

            if ($result->isUnregistered()) {
                $device->delete();

                continue;
            }

            Log::warning('FCM push delivery failed', [
                'user_id' => $notifiable->id,
                'device_token_id' => $device->id,
                'platform' => $device->platform,
                'http_status' => $result->httpStatus,
                'error_code' => $result->errorCode,
                'error_message' => $result->errorMessage,
                'retryable' => $result->isRetryable(),
            ]);

            if ($result->isRetryable() && ! $retryableFailure instanceof FcmSendResult) {
                $retryableFailure = $result;
            }
        }

        // Only retry the queued notification job when every device failed with at least
        // one transient error, so already-notified devices do not receive duplicates.
        if ($sentCount === 0 && $retryableFailure !== null) {
            throw new \RuntimeException(
                'FCM push failed with retryable error: '.($retryableFailure->errorMessage ?? $retryableFailure->errorCode ?? 'HTTP '.$retryableFailure->httpStatus)
            );
        }
    }
}
