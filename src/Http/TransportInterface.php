<?php

declare(strict_types=1);

namespace SMSBayim\Http;

use SMSBayim\Exception\ConnectionException;

/**
 * HTTP taşıyıcısı. Varsayılan CurlTransport'tur; Laravel (Guzzle/Http), WHMCS, WiseCP veya OpenCart kendi istemcisini
 * bu arayüzle verebilir. Ağ hatasında ConnectionException fırlatılmalı (yanıt alınamadı = sonuç bilinmiyor).
 */
interface TransportInterface
{
    /**
     * @param array<string, string> $headers
     * @throws ConnectionException
     */
    public function send(string $method, string $url, array $headers, ?string $body, int $timeout): Response;
}
