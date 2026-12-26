<?php

declare(strict_types=1);

namespace SMSBayim\Exception;

/**
 * API'nin {"error": {"code", "message", "fields"?}} yanıtı. Kod listesi API dokümantasyonundadır
 * (ör. validation_failed, invalid_api_key, operation_not_allowed, insufficient_balance, sender_not_allowed,
 * not_cancellable, idempotency_conflict, rate_limited).
 */
final class ApiException extends SMSBayimException
{
    /** @var int */
    private $status;
    /** @var string */
    private $errorCode;
    /** @var array<string, string> */
    private $fields;
    /** @var int|null */
    private $retryAfter;

    /** @param array<string, string> $fields */
    public function __construct(int $status, string $errorCode, string $message, array $fields = [], ?int $retryAfter = null)
    {
        parent::__construct($message, $status);
        $this->status = $status;
        $this->errorCode = $errorCode;
        $this->fields = $fields;
        $this->retryAfter = $retryAfter;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    /** API hata kodu, ör. "insufficient_balance". */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /** @return array<string, string> Alan adı => hata (validation_failed için). */
    public function getFields(): array
    {
        return $this->fields;
    }

    /** 429 yanıtındaki Retry-After (saniye). */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }

    /**
     * 4xx: istek kesin reddedildi, aynı istekle yeniden denemek sonuç değiştirmez.
     * Hariç: 429 (bekleyip tekrar) ve 409 idempotency_in_progress (ilk istek sürüyor; aynı anahtarla tekrar sonucu döndürür).
     */
    public function isDefinitive(): bool
    {
        if ($this->status === 429 || $this->errorCode === 'idempotency_in_progress') {
            return false;
        }
        return $this->status >= 400 && $this->status < 500;
    }
}
