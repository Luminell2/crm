<?php

namespace App\Services;

readonly class FcmSendResult
{
    public function __construct(
        public string $status,
        public ?int $httpStatus = null,
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
        public bool $retryable = false,
    ) {}

    public static function sent(int $httpStatus = 200): self
    {
        return new self(status: 'sent', httpStatus: $httpStatus);
    }

    public static function unregistered(int $httpStatus, ?string $errorCode, ?string $errorMessage): self
    {
        return new self(
            status: 'unregistered',
            httpStatus: $httpStatus,
            errorCode: $errorCode,
            errorMessage: $errorMessage,
        );
    }

    public static function failed(?int $httpStatus, ?string $errorCode, ?string $errorMessage, bool $retryable): self
    {
        return new self(
            status: 'failed',
            httpStatus: $httpStatus,
            errorCode: $errorCode,
            errorMessage: $errorMessage,
            retryable: $retryable,
        );
    }

    public function isSent(): bool
    {
        return $this->status === 'sent';
    }

    public function isUnregistered(): bool
    {
        return $this->status === 'unregistered';
    }

    public function isRetryable(): bool
    {
        return $this->retryable;
    }
}
