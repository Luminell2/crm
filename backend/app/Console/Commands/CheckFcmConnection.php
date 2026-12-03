<?php

namespace App\Console\Commands;

use App\Services\FcmClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('fcm:check {--token= : Send a real test push to a specific FCM token}')]
#[Description('Verify Firebase OAuth2 credentials and FCM HTTP v1 connectivity')]
class CheckFcmConnection extends Command
{
    public function handle(FcmClient $fcm): int
    {
        if (! $fcm->isConfigured()) {
            $this->error('FCM is not configured or disabled (check FCM_ENABLED and FIREBASE_CREDENTIALS / FIREBASE_CREDENTIALS_JSON).');

            return self::FAILURE;
        }

        try {
            $status = $fcm->check();
        } catch (\Throwable $e) {
            $this->error('FCM check failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Project: {$status['project_id']}");
        $this->info("Service account: {$status['client_email']}");

        if (! $status['fcm_reachable']) {
            $this->error('FCM unreachable: '.$status['detail']);

            return self::FAILURE;
        }

        $this->info($status['detail']);

        $token = $this->option('token');
        if (is_string($token) && $token !== '') {
            $result = $fcm->send(
                token: $token,
                title: 'CRM · Тест уведомлений',
                body: 'Проверка отправки push через FCM HTTP v1',
                data: ['type' => 'fcm_check', 'route' => '/'],
                clickUrl: rtrim((string) config('crm.frontend_url'), '/').'/',
            );

            if (! $result->isSent()) {
                $this->error(sprintf(
                    'Test push failed (%s / HTTP %s): %s',
                    $result->errorCode ?? 'unknown',
                    $result->httpStatus ?? '-',
                    $result->errorMessage ?? 'no detail',
                ));

                return self::FAILURE;
            }

            $this->info('Test push sent successfully.');
        }

        return self::SUCCESS;
    }
}
