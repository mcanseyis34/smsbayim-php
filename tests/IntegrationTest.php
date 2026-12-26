<?php
// Gerçek HTTP ile uçtan uca test. Yalnızca yerel SMSBayim kurulumuna (sahte operatör) karşı çalışır; canlı API'ye istek atmaz.
//   SMSBAYIM_TEST_URL=http://127.0.0.1:8093/api/v1
//   SMSBAYIM_TEST_KEYS='{"live":"sk_live_…","test":"sk_test_…","sms":"…","read":"…","otp":"…"}'   (sms/read/otp: yalnızca o yetkiye sahip anahtarlar)
//   SMSBAYIM_TEST_SENDER=onaylı başlık
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (strpos($class, 'SMSBayim\\') === 0) {
        require __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, 9)) . '.php';
    }
});

use SMSBayim\Client;
use SMSBayim\Exception\ApiException;
use SMSBayim\Exception\ConnectionException;

$url = (string) getenv('SMSBAYIM_TEST_URL');
$keys = json_decode((string) getenv('SMSBAYIM_TEST_KEYS'), true);
$sender = (string) getenv('SMSBAYIM_TEST_SENDER');
if (!preg_match('#^http://127\.0\.0\.1:\d+/#', $url) || !is_array($keys) || $sender === '') {
    fwrite(STDERR, "ATLANDI: SMSBAYIM_TEST_URL (http://127.0.0.1:…), SMSBAYIM_TEST_KEYS ve SMSBAYIM_TEST_SENDER gerekli.\n");
    exit(2);
}

$failed = 0;
$check = static function (string $name, bool $ok, $detail = '') use (&$failed): void {
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'OK   ' : 'HATA ') . $name . ($ok ? '' : ' — ' . json_encode($detail, JSON_UNESCAPED_UNICODE)) . "\n";
};
$error = static function (callable $fn): string {
    try {
        $fn();
    } catch (ApiException $e) {
        return $e->getStatus() . ' ' . $e->getErrorCode();
    } catch (ConnectionException $e) {
        return 'baglanti';
    }
    return 'hata yok';
};
$client = static function (string $key) use ($url, $keys): Client {
    return new Client($keys[$key] ?? $key, ['base_url' => $url, 'timeout' => 10]);
};
$c = $client('live');
$run = bin2hex(random_bytes(4));
$plan = static function (string $ref) use ($c, $sender, $run): array {
    return $c->sendSms(['to' => ['905320000001'], 'message' => 'Planlı deneme', 'sender' => $sender, 'reference' => $ref,
        'send_at' => date('c', time() + 86400)], $run . '-' . $ref);
};

$check('getSenders onaylı başlığı döner', in_array($sender, array_column($c->getSenders()['data'], 'name'), true));

$start = $c->getBalance()['sms'];
$sent = [$plan('a'), $plan('b'), $plan('c')];
$check('send_at verilen gönderim planlanır ve kredi düşer', array_unique(array_column($sent, 'status')) === ['scheduled'] && $c->getBalance()['sms'] === $start - 3, $sent);
$check('Aynı Idempotency-Key ikinci kayıt açmaz', $c->sendSms(['to' => ['905320000001'], 'message' => 'tek', 'sender' => $sender], $run . '-tek')['id']
    === $c->sendSms(['to' => ['905320000001'], 'message' => 'tek', 'sender' => $sender], $run . '-tek')['id']);
$start = $c->getBalance()['sms'];

$seen = [];
$before = null;
$pages = 0;
do {
    $page = $c->listSms(['status' => 'scheduled', 'limit' => 2, 'before' => $before]);
    $seen = array_merge($seen, array_column($page['data'], 'id'));
    $before = $page['next'];
} while ($before !== null && ++$pages < 20);
$check('listSms sayfaları birleşince planlı üç kayıt yeniden eskiye, yinelenmeden gelir', array_slice($seen, 0, 3) === array_reverse(array_column($sent, 'id'))
    && count($seen) === count(array_unique($seen)), $seen);
$one = $c->listSms(['limit' => 1, 'status' => 'scheduled'])['data'][0];
$check('Özet, OpenAPI alanlarını taşır; metin ve numara dönmez', array_keys($one) === ['id', 'status', 'reference', 'sender', 'parts', 'recipient_count', 'cost', 'created_at', 'scheduled_at']
    && $one['reference'] === 'c', $one);

$cancelled = $c->cancelSms($sent[0]['id']);
$check('cancelSms planlı gönderimi iptal eder, kredi geri gelir', $cancelled['status'] === 'cancelled' && $cancelled['id'] === $sent[0]['id'] && $c->getBalance()['sms'] === $start + 1, $cancelled);
$check('Tekrarlanan iptal aynı yanıtı döner, ikinci iade olmaz', $c->cancelSms($sent[0]['id']) === $cancelled && $c->getBalance()['sms'] === $start + 1);
$check('İptal edilen kayıt cancelled süzgecinde ve getSms\'te görünür', in_array($sent[0]['id'], array_column($c->listSms(['status' => 'cancelled'])['data'], 'id'), true)
    && $c->getSms($sent[0]['id'])['status'] === 'cancelled');
$now = $c->sendSms(['to' => ['905320000001'], 'message' => 'hemen', 'sender' => $sender], $run . '-hemen');
$check('Başlamış gönderim iptal edilemez', $error(static fn () => $c->cancelSms($now['id'])) === '409 not_cancellable', $now);
$check('Olmayan gönderim', $error(static fn () => $c->cancelSms('msg_0')) === '404 not_found');
$check('Başkasının ya da olmayan kaydın before değeri', $error(static fn () => $c->listSms(['before' => 'msg_0'])) === '400 validation_failed');

$t = $client('test');
$check('Test anahtarı: liste boş, iptal 404, gönderim yalnızca doğrulanır', $t->listSms() ['data'] === [] && $t->listSms()['test'] === true
    && $error(static fn () => $t->cancelSms($sent[1]['id'])) === '404 not_found'
    && $t->sendSms(['to' => ['905320000001'], 'message' => 'x', 'sender' => $sender])['status'] === 'validated');

[$sms, $read, $otp] = [$client('sms'), $client('read'), $client('otp')];
$denied = '403 operation_not_allowed';
$check('Yalnızca okuma yetkisi: listeler, iptal edemez, gönderemez', isset($read->listSms()['data'], $read->getSenders()['data'], $read->getBalance()['sms'])
    && $error(static fn () => $read->cancelSms($sent[1]['id'])) === $denied && $error(static fn () => $read->sendSms(['to' => ['905320000001'], 'message' => 'x'])) === $denied);
$check('Yalnızca gönderim yetkisi: iptal eder, listeleyemez, başlık okuyamaz', $error(static fn () => $sms->listSms()) === $denied
    && $error(static fn () => $sms->getSenders()) === $denied && $sms->cancelSms($sent[1]['id'])['status'] === 'cancelled');
$check('Yalnızca doğrulama kodu yetkisi: üç yeni işlem de kapalı', $error(static fn () => $otp->listSms()) === $denied
    && $error(static fn () => $otp->cancelSms($sent[2]['id'])) === $denied && $error(static fn () => $otp->getSenders()) === $denied);
$check('Geçersiz anahtar', $error(static fn () => $client('sk_live_' . str_repeat('0', 48))->listSms()) === '401 invalid_api_key');
$c->cancelSms($sent[2]['id']);

$socket = stream_socket_server('tcp://127.0.0.1:0');
$silent = 'http://' . stream_socket_get_name($socket, false) . '/api/v1';
$at = microtime(true);
$check('Yanıt vermeyen sunucu: zaman aşımı ConnectionException', $error(static fn () => (new Client('sk_test_x', ['base_url' => $silent, 'timeout' => 1]))->cancelSms('msg_0')) === 'baglanti'
    && microtime(true) - $at < 5);
fclose($socket);
$check('Kapalı sunucu: ConnectionException', $error(static fn () => (new Client('sk_test_x', ['base_url' => $silent, 'timeout' => 3]))->getSenders()) === 'baglanti');

echo $failed ? "\n{$failed} HATA\n" : "\nTümü başarılı\n";
exit($failed ? 1 : 0);
