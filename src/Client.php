<?php

declare(strict_types=1);

namespace SMSBayim;

use SMSBayim\Exception\ApiException;
use SMSBayim\Exception\SMSBayimException;
use SMSBayim\Http\CurlTransport;
use SMSBayim\Http\TransportInterface;

/**
 * SMSBayim REST API v1 istemcisi. API sözleşmesini değiştirmez: alan adları ve yanıtlar API'deki gibidir,
 * yanıt gövdesi dizi olarak döner. Otomatik yeniden deneme yapmaz; yeniden denemek isteyen aynı Idempotency-Key'i verir.
 *
 *   $sms = new \SMSBayim\Client('sk_live_...');
 *   $r = $sms->sendSms(['to' => ['05001234567'], 'message' => 'Merhaba'], 'fatura-1042-hatirlatma');
 */
final class Client
{
    public const VERSION = '0.1.0';
    public const DEFAULT_BASE_URL = 'https://smsbayim.net/api/v1';

    /** @var string */
    private $apiKey;
    /** @var string */
    private $baseUrl;
    /** @var TransportInterface */
    private $transport;
    /** @var int */
    private $timeout;

    /**
     * @param array{base_url?: string, timeout?: int, transport?: TransportInterface} $options
     */
    public function __construct(string $apiKey, array $options = [])
    {
        $apiKey = trim($apiKey);
        if ($apiKey === '') {
            throw new SMSBayimException('API anahtarı boş olamaz.');
        }
        $this->apiKey = $apiKey;
        $this->baseUrl = rtrim($options['base_url'] ?? self::DEFAULT_BASE_URL, '/');
        if (strpos($this->baseUrl, 'https://') !== 0 && !preg_match('#^http://(127\.0\.0\.1|localhost)(:\d+)?/#', $this->baseUrl . '/')) {
            // API anahtarı açık metinle gitmesin: yalnızca HTTPS (yerel test sunucusu hariç).
            throw new SMSBayimException('base_url HTTPS olmalı.');
        }
        $this->transport = $options['transport'] ?? new CurlTransport();
        $this->timeout = max(1, (int) ($options['timeout'] ?? 15));
    }

    /** sk_test_ anahtarı SMS göndermez, bakiyeden düşmez; yanıtta "test": true döner. */
    public function isTestKey(): bool
    {
        return strpos($this->apiKey, 'sk_test_') === 0;
    }

    /**
     * POST /sms
     * @param array{to: string|string[], message: string, sender?: string, type?: string, reference?: string, send_at?: string} $params
     * @return array<string, mixed> 202: id, status, reference, encoding, parts, recipients, rejected, cost
     */
    public function sendSms(array $params, ?string $idempotencyKey = null): array
    {
        return $this->request('POST', '/sms', $params, $idempotencyKey);
    }

    /** GET /sms/{id} — gönderim ve alıcı durumları. */
    public function getSms(string $id): array
    {
        if (!preg_match('/^msg_[0-9A-Z]+$/', $id)) {
            throw new SMSBayimException('Geçersiz gönderim kimliği: ' . $id);
        }
        return $this->request('GET', '/sms/' . $id);
    }

    /** GET /balance — {"sms": int} */
    public function getBalance(): array
    {
        return $this->request('GET', '/balance');
    }

    /**
     * POST /otp — kodu SMSBayim üretir ve gönderir; dönen verification_id ile doğrulanır.
     * @param array{to: string, sender?: string, template?: string, length?: int, ttl?: int} $params
     * @return array<string, mixed> 202: verification_id, expires_at
     */
    public function sendOtp(array $params, ?string $idempotencyKey = null): array
    {
        return $this->request('POST', '/otp', $params, $idempotencyKey);
    }

    /**
     * POST /otp/verify
     * @return array<string, mixed> verified (bool); başarısızsa reason: invalid_code | expired | already_used | too_many_attempts
     */
    public function verifyOtp(string $verificationId, string $code): array
    {
        return $this->request('POST', '/otp/verify', ['verification_id' => $verificationId, 'code' => $code]);
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $body = null, ?string $idempotencyKey = null): array
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Accept' => 'application/json',
            'User-Agent' => 'smsbayim-php/' . self::VERSION . ' PHP/' . PHP_VERSION,
        ];
        $json = null;
        if ($body !== null) {
            $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json === false) {
                throw new SMSBayimException('İstek gövdesi JSON\'a çevrilemedi: ' . json_last_error_msg());
            }
            $headers['Content-Type'] = 'application/json; charset=utf-8';
        }
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            if (strlen($idempotencyKey) > 100) {
                throw new SMSBayimException('Idempotency-Key en fazla 100 karakter olabilir.');
            }
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        $res = $this->transport->send($method, $this->baseUrl . $path, $headers, $json, $this->timeout);
        $data = json_decode($res->body, true);
        if ($res->status >= 200 && $res->status < 300) {
            if (!is_array($data)) {
                throw new ApiException($res->status, 'invalid_response', 'API geçerli JSON döndürmedi.');
            }
            return $data;
        }
        $err = is_array($data) && is_array($data['error'] ?? null) ? $data['error'] : [];
        $retry = $res->header('Retry-After');
        throw new ApiException(
            $res->status,
            (string) ($err['code'] ?? 'http_' . $res->status),
            (string) ($err['message'] ?? 'HTTP ' . $res->status),
            is_array($err['fields'] ?? null) ? $err['fields'] : [],
            $retry !== null && ctype_digit($retry) ? (int) $retry : null
        );
    }
}
