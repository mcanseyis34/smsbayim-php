<?php

declare(strict_types=1);

namespace SMSBayim\Exception;

/**
 * Yanıt alınamadı (DNS, zaman aşımı, TLS). Sonuç bilinmiyor: SMS gitmiş olabilir.
 * Yeniden denerken AYNI Idempotency-Key kullanılmalı; sunucu aynı gövdeyi ikinci kez göndermez.
 */
final class ConnectionException extends SMSBayimException
{
}
