# SMSBayim PHP SDK

SMSBayim REST API v1 için resmi PHP istemcisi. PHP 7.4+ ile çalışır, `ext-json` dışında bağımlılığı yoktur. Varsayılan HTTP taşıyıcısı `ext-curl` kullanır.

> Durum: 0.2.0. Sürümler [Semantic Versioning](https://semver.org/lang/tr/) ile numaralanır; değişiklikler [CHANGELOG](https://github.com/mcanseyis34/smsbayim-php/blob/main/CHANGELOG.md) dosyasında.

## Kurulum

```bash
composer require smsbayim/smsbayim-php
```

## Kullanım

```php
$sms = new \SMSBayim\Client(getenv('SMSBAYIM_API_KEY'));

// Gönderim: aynı Idempotency-Key ile tekrar edilen istek ikinci SMS göndermez.
$r = $sms->sendSms([
    'to'      => ['05001234567'],
    'message' => 'Faturanızın son ödeme tarihi yarın.',
    'sender'  => 'MARKAM',         // boşsa hesabın varsayılan başlığı
    'type'    => 'informational',  // informational | commercial | order
], 'fatura-1042-hatirlatma');
// $r['id'], $r['status'], $r['parts'], $r['cost']['sms'], $r['rejected']

$durum = $sms->getSms($r['id']);
$bakiye = $sms->getBalance()['sms'];

// OTP: kodu SMSBayim üretir ve saklar.
$otp = $sms->sendOtp(['to' => '05001234567'], 'giris-' . $userId);
$sonuc = $sms->verifyOtp($otp['verification_id'], $_POST['kod']);
if ($sonuc['verified']) { /* giriş */ }
```

### Gönderimleri listeleme

Hesabın gönderimleri yeniden eskiye döner. Mesaj metni ve alıcı numarası listede yer almaz; alıcı durumları için `getSms()` kullanılır.

```php
$once = null;
do {
    $sayfa = $sms->listSms(['status' => 'scheduled', 'limit' => 100, 'before' => $once]);
    foreach ($sayfa['data'] as $g) {
        echo $g['id'], ' ', $g['status'], ' ', $g['reference'], "\n";
    }
    $once = $sayfa['next']; // son sayfada null
} while ($once !== null);
```

| Süzgeç | Değer |
|---|---|
| `limit` | 1–100, varsayılan 20 |
| `before` | Önceki yanıtın `next` değeri |
| `status` | `scheduled`, `queued`, `sending`, `completed`, `failed`, `cancelled` (`Client::SMS_STATUSES`) |

### Planlı gönderim ve iptal

```php
$r = $sms->sendSms([
    'to'      => ['05001234567'],
    'message' => 'Yarınki randevunuzu hatırlatırız.',
    'send_at' => '2027-03-01T10:00:00+03:00', // en az 5 dakika, en fazla 90 gün sonrası
], 'randevu-881');

try {
    $sms->cancelSms($r['id']);   // status: cancelled
} catch (\SMSBayim\Exception\ApiException $e) {
    if ($e->getErrorCode() !== 'not_cancellable') {
        throw $e;
    }
    // Gönderim başlamış ya da bitmiş: SMS geri alınamaz.
}
```

- Yalnızca `scheduled` durumundaki, zamanı gelmemiş gönderim iptal edilir. Gönderim sırasında düşülen kredi hesaba geri döner.
- İptal tekrarlanabilir. Yanıt alınamazsa (`ConnectionException`) aynı çağrıyı yineleyin: iptal edilmiş gönderim aynı yanıtı döner, ikinci iade olmaz.
- `send_at` değerine saat dilimini ekleyin; eklenmezse Türkiye saati kabul edilir.

### Onaylı gönderici başlıkları

```php
$basliklar = array_column($sms->getSenders()['data'], 'name'); // ör. ['MARKANIZ']
```

`sendSms()` çağrısındaki `sender` bu listedeki adlardan biri olmalıdır.

Yanıtlar API'nin JSON gövdesiyle aynı dizilerdir. Alan adları ve kodlar için: https://smsbayim.net/api-dokumantasyonu

## Hatalar

| İstisna | Ne zaman | Ne yapmalı |
|---|---|---|
| `ApiException` | API `{"error": {...}}` döndü | `getErrorCode()` ile karar verin. `isDefinitive()` true ise aynı istek tekrar edilmez (ör. `insufficient_balance`, `sender_not_allowed`, `not_cancellable`, `operation_not_allowed`). `rate_limited` için `getRetryAfter()` saniye bekleyin. `idempotency_in_progress` (409) kesin ret değildir: ilk istek sürüyordur, kısa süre sonra **aynı** Idempotency-Key ile tekrar edin. |
| `ConnectionException` | Yanıt alınamadı | SMS gitmiş olabilir. Yeniden denerken **aynı** Idempotency-Key'i verin. |
| `SMSBayimException` | Tümünün tabanı; ayrıca yerel doğrulama (boş anahtar, HTTP adres, geçersiz kimlik) | — |

SDK kendiliğinden yeniden deneme yapmaz. Bu karar bilinçlidir: hangi işin yeniden deneneceğine çağıran karar verir (kuyruk, cron).

## Anahtar yetkileri

API anahtarına panelde yetki verilebilir. Yetkisi olmayan işlem `ApiException` (403 `operation_not_allowed`) fırlatır.

| Anahtar yetkisi | Metotlar |
|---|---|
| SMS gönderme | `sendSms`, `cancelSms` |
| Doğrulama kodu | `sendOtp`, `verifyOtp` |
| Okuma | `listSms`, `getSms`, `getSenders`, `getBalance` |

Yetki seçilmemiş anahtar bütün işlemleri yapar. Hesap "Yalnızca OTP" yetkisindeyse anahtardan bağımsız olarak yalnızca doğrulama kodu metotları çalışır.

## Test anahtarı

`sk_test_` ile başlayan anahtar SMS göndermez ve bakiyeden düşmez. Yanıtta `"test": true` döner. `getSms`, `cancelSms` ve `verifyOtp` test anahtarıyla 404 döner; `listSms` boş liste döner. Geliştirme ortamında bunu kullanın; `$sms->isTestKey()` ile kontrol edebilirsiniz.

## Kendi HTTP istemcinizi kullanma

`SMSBayim\Http\TransportInterface` arayüzünü uygulayıp `['transport' => $t]` olarak verin. Ağ hatasında `ConnectionException` fırlatmalıdır.

## Platformlar

Platform eklentileri bu paketin üzerine ince bir katman olarak kurulabilir; API çağrısı, hata ve idempotency mantığı tek yerde kalır. Resmi WooCommerce eklentisi için: https://smsbayim.net/api-dokumantasyonu

## Test

```bash
php tests/ClientTest.php
```

Testler sahte taşıyıcıyla çalışır, ağa çıkmaz. `tests/IntegrationTest.php` yalnızca yerel bir SMSBayim kurulumuna karşı çalışır (dosyanın başındaki ortam değişkenleri verilmezse atlanır).

## Lisans

MIT
