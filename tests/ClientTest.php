<?php
// SDK testi: sahte taşıyıcı ile; ağa çıkmaz, SMS göndermez. Çalıştırma: php sdk/php/tests/ClientTest.php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (strpos($class, 'SMSBayim\\') === 0) {
        require __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 9)) . '.php';
    }
});

use SMSBayim\Client;
use SMSBayim\Exception\ApiException;
use SMSBayim\Exception\ConnectionException;
use SMSBayim\Exception\SMSBayimException;
use SMSBayim\Http\Response;
use SMSBayim\Http\TransportInterface;

final class FakeTransport implements TransportInterface
{
    public $calls = [];
    public $next = [];

    public function send(string $method, string $url, array $headers, ?string $body, int $timeout): Response
    {
        $this->calls[] = compact('method', 'url', 'headers', 'body', 'timeout');
        $r = array_shift($this->next);
        if ($r instanceof \Throwable) {
            throw $r;
        }
        return $r ?? new Response(200, [], '{}');
    }
}

$results = [];
$check = static function (string $name, bool $ok, string $detail = '') use (&$results): void {
    $results[] = $ok;
    echo ($ok ? 'OK   ' : 'HATA ') . $name . ($ok || $detail === '' ? '' : ' — ' . $detail) . "\n";
};
$throws = static function (callable $fn): ?\Throwable {
    try {
        $fn();
    } catch (\Throwable $e) {
        return $e;
    }
    return null;
};

$t = new FakeTransport();
$c = new Client('sk_test_abc', ['transport' => $t]);

$t->next[] = new Response(202, [], '{"id":"msg_01ABC","status":"queued","reference":null,"encoding":"turkish","parts":1,"recipients":1,"rejected":[],"cost":{"sms":1}}');
$r = $c->sendSms(['to' => ['05001234567'], 'message' => 'Merhaba Ömer', 'type' => 'informational'], 'fatura-1042');
$call = $t->calls[0];
$check('sendSms: POST /api/v1/sms, Bearer anahtar, JSON gövde ve Idempotency-Key', $call['method'] === 'POST'
    && $call['url'] === 'https://smsbayim.net/api/v1/sms'
    && $call['headers']['Authorization'] === 'Bearer sk_test_abc'
    && $call['headers']['Idempotency-Key'] === 'fatura-1042'
    && json_decode((string) $call['body'], true) === ['to' => ['05001234567'], 'message' => 'Merhaba Ömer', 'type' => 'informational']
    && strpos((string) $call['body'], 'Ömer') !== false, json_encode($call));
$check('sendSms: yanıt gövdesi API\'deki alan adlarıyla döner', $r['id'] === 'msg_01ABC' && $r['cost']['sms'] === 1);

$t->next[] = new Response(200, [], '{"sms":1250}');
$check('getBalance: GET /balance, gövde yok', $c->getBalance() === ['sms' => 1250] && $t->calls[1]['method'] === 'GET' && $t->calls[1]['body'] === null
    && !isset($t->calls[1]['headers']['Content-Type']));

$t->next[] = new Response(200, [], '{"id":"msg_01ABC","status":"sent","recipients":[]}');
$c->getSms('msg_01ABC');
$check('getSms: GET /sms/{id}', $t->calls[2]['url'] === 'https://smsbayim.net/api/v1/sms/msg_01ABC');
$check('getSms: geçersiz kimlik istek atmadan reddedilir (yol enjeksiyonu yok)', $throws(static fn () => $c->getSms('../balance')) instanceof SMSBayimException && count($t->calls) === 3);

$t->next[] = new Response(202, [], '{"verification_id":"otp_9","expires_at":"2026-12-13T10:03:00+03:00"}');
$c->sendOtp(['to' => '05001234567'], 'giris-77');
$t->next[] = new Response(200, [], '{"verified":false,"reason":"invalid_code","attempts_left":4}');
$v = $c->verifyOtp('otp_9', '123456');
$check('OTP: POST /otp ve /otp/verify gövdeleri', $t->calls[3]['url'] === 'https://smsbayim.net/api/v1/otp'
    && json_decode((string) $t->calls[4]['body'], true) === ['verification_id' => 'otp_9', 'code' => '123456']
    && $v['verified'] === false && $v['reason'] === 'invalid_code');

$t->next[] = new Response(402, [], '{"error":{"code":"insufficient_balance","message":"Yetersiz bakiye."}}');
$e = $throws(static fn () => $c->sendSms(['to' => ['05001234567'], 'message' => 'x']));
$check('Hata yanıtı ApiException: kod, mesaj, durum, kesin ret', $e instanceof ApiException && $e->getErrorCode() === 'insufficient_balance'
    && $e->getStatus() === 402 && $e->getMessage() === 'Yetersiz bakiye.' && $e->isDefinitive());

$t->next[] = new Response(400, [], '{"error":{"code":"validation_failed","message":"Eksik veya hatalı alan.","fields":{"to":"En az bir numara içeren dizi olmalı."}}}');
$e = $throws(static fn () => $c->sendSms(['message' => 'x']));
$check('validation_failed alan hataları okunur', $e instanceof ApiException && $e->getFields() === ['to' => 'En az bir numara içeren dizi olmalı.']);

$t->next[] = new Response(429, ['Retry-After' => '30'], '{"error":{"code":"rate_limited","message":"Hız sınırı aşıldı."}}');
$e = $throws(static fn () => $c->getBalance());
$check('429: Retry-After okunur, kesin ret sayılmaz', $e instanceof ApiException && $e->getRetryAfter() === 30 && !$e->isDefinitive());

$t->next[] = new Response(409, [], '{"error":{"code":"idempotency_in_progress","message":"Aynı Idempotency-Key ile gönderilen istek hâlâ işleniyor."}}');
$e = $throws(static fn () => $c->sendSms(['to' => ['05001234567'], 'message' => 'x'], 'k-0'));
$check('409 idempotency_in_progress kesin ret sayılmaz (aynı anahtarla tekrar)', $e instanceof ApiException && $e->getStatus() === 409 && !$e->isDefinitive());
$t->next[] = new Response(409, [], '{"error":{"code":"idempotency_conflict","message":"Anahtar farklı içerikle kullanılmış."}}');
$e = $throws(static fn () => $c->sendSms(['to' => ['05001234567'], 'message' => 'y'], 'k-0'));
$check('409 idempotency_conflict kesin ret', $e instanceof ApiException && $e->isDefinitive());
$before = count($t->calls);
$t->next[] = new Response(409, [], '{"error":{"code":"idempotency_in_progress","message":"İstek hâlâ işleniyor."}}');
$t->next[] = new Response(202, [], '{"id":"msg_01ABC","status":"queued"}');
$e = $throws(static fn () => $c->sendSms(['to' => ['05001234567'], 'message' => 'x'], 'k-2'));
$r = $c->sendSms(['to' => ['05001234567'], 'message' => 'x'], 'k-2');
$check('409 idempotency_in_progress sonrası aynı anahtar ve gövdeyle tekrar ilk sonucu alır', $e instanceof ApiException && !$e->isDefinitive()
    && $r['id'] === 'msg_01ABC' && $t->calls[$before]['headers']['Idempotency-Key'] === 'k-2' && $t->calls[$before + 1]['headers']['Idempotency-Key'] === 'k-2'
    && $t->calls[$before]['body'] === $t->calls[$before + 1]['body']);

$t->next[] = new Response(502, [], '<html>Bad gateway</html>');
$e = $throws(static fn () => $c->getBalance());
$check('JSON olmayan hata gövdesi: http_502 kodu', $e instanceof ApiException && $e->getErrorCode() === 'http_502');

$before = count($t->calls);
$t->next[] = new ConnectionException('zaman aşımı');
$t->next[] = new Response(202, [], '{"id":"msg_01ABC","status":"queued"}');
$e = $throws(static fn () => $c->sendSms(['to' => ['05001234567'], 'message' => 'x'], 'k-1'));
$c->sendSms(['to' => ['05001234567'], 'message' => 'x'], 'k-1');
$check('Bağlantı hatası otomatik yeniden denenmez; çağıran aynı anahtarla tekrarlar', $e instanceof ConnectionException
    && count($t->calls) === $before + 2 && $t->calls[$before]['headers']['Idempotency-Key'] === $t->calls[$before + 1]['headers']['Idempotency-Key']);

$check('HTTP base_url reddedilir (anahtar açık metinle gitmez)', $throws(static fn () => new Client('sk_live_x', ['base_url' => 'http://smsbayim.net/api/v1', 'transport' => $t])) instanceof SMSBayimException);
$check('Yerel test sunucusu HTTP olabilir', $throws(static fn () => new Client('sk_live_x', ['base_url' => 'http://127.0.0.1:8080/api/v1', 'transport' => $t])) === null);
$check('Boş anahtar reddedilir', $throws(static fn () => new Client('  ')) instanceof SMSBayimException);
$check('Uzun Idempotency-Key istek atmadan reddedilir', $throws(static fn () => $c->sendSms(['to' => ['1'], 'message' => 'x'], str_repeat('a', 101))) instanceof SMSBayimException);
$check('sk_test_ anahtarı tanınır', $c->isTestKey() && !(new Client('sk_live_x', ['transport' => $t]))->isTestKey());

$fail = count(array_filter($results, static fn ($r) => !$r));
echo "\n" . (count($results) - $fail) . '/' . count($results) . " başarılı\n";
exit($fail > 0 ? 1 : 0);
