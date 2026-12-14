# SMSBayim PHP SDK

SMSBayim REST API v1 için resmi PHP istemcisi. PHP 7.4+ ile çalışır, `ext-json` dışında bağımlılığı yoktur. Varsayılan HTTP taşıyıcısı `ext-curl` kullanır.

> Durum: 0.1.0 taslak. Packagist'te henüz yayımlanmadı (bkz. "Yayın").

## Kurulum

```bash
composer require smsbayim/smsbayim-php
```

## Kullanım

```php
$sms = new \SMSBayim\Client(getenv('SMSBAYIM_API_KEY'));

// Gönderim: aynı Idempotency-Key ile tekrar edilen istek ikinci SMS göndermez.
$r = $sms->sendSms([
    'to'      => ['05321234567'],
    'message' => 'Faturanızın son ödeme tarihi yarın.',
    'sender'  => 'MARKAM',         // boşsa hesabın varsayılan başlığı
    'type'    => 'informational',  // informational | commercial | order
], 'fatura-1042-hatirlatma');
// $r['id'], $r['status'], $r['parts'], $r['cost']['sms'], $r['rejected']

$durum = $sms->getSms($r['id']);
$bakiye = $sms->getBalance()['sms'];

// OTP: kodu SMSBayim üretir ve saklar.
$otp = $sms->sendOtp(['to' => '05321234567'], 'giris-' . $userId);
$sonuc = $sms->verifyOtp($otp['verification_id'], $_POST['kod']);
if ($sonuc['verified']) { /* giriş */ }
```

Yanıtlar API'nin JSON gövdesiyle aynı dizilerdir. Alan adları ve kodlar için: https://smsbayim.net/api-dokumantasyonu

## Hatalar

| İstisna | Ne zaman | Ne yapmalı |
|---|---|---|
| `ApiException` | API `{"error": {...}}` döndü | `getErrorCode()` ile karar verin. `isDefinitive()` true ise aynı istek tekrar edilmez (ör. `insufficient_balance`, `sender_not_allowed`). `rate_limited` için `getRetryAfter()` saniye bekleyin. |
| `ConnectionException` | Yanıt alınamadı | SMS gitmiş olabilir. Yeniden denerken **aynı** Idempotency-Key'i verin. |
| `SMSBayimException` | Tümünün tabanı; ayrıca yerel doğrulama (boş anahtar, HTTP adres, geçersiz kimlik) | — |

SDK kendiliğinden yeniden deneme yapmaz. Bu karar bilinçlidir: hangi işin yeniden deneneceğine çağıran karar verir (kuyruk, cron).

## Test anahtarı

`sk_test_` ile başlayan anahtar SMS göndermez ve bakiyeden düşmez. Yanıtta `"test": true` döner. `getSms` ve `verifyOtp` test anahtarıyla 404 döner. Geliştirme ortamında bunu kullanın; `$sms->isTestKey()` ile kontrol edebilirsiniz.

## Kendi HTTP istemcinizi kullanma

`SMSBayim\Http\TransportInterface` arayüzünü uygulayıp `['transport' => $t]` olarak verin. Ağ hatasında `ConnectionException` fırlatmalıdır.

## Platformlar

Platform eklentileri bu paketin üzerine ince birer katman olarak kurulur. API çağrısı, hata ve idempotency mantığı tek yerde kalır.

- **Laravel:** servis sağlayıcı `Client`'ı `config('services.smsbayim.key')` ile singleton bağlar. Bildirim kanalı (`toSmsbayim()`) `sendSms` çağırır. Idempotency-Key olarak bildirim kimliği kullanılır.
- **WHMCS:** `modules/notifications/smsbayim` ve `includes/hooks` (InvoiceCreated, InvoicePaid, TicketReply). Composer kullanılmayan kurulumlar için paket `vendor/` ile birlikte ZIP olarak dağıtılır. Anahtar, `ServiceKey` yerine modül ayarında şifreli alanda tutulur.
- **WiseCP:** SMS modülü sınıfı (`modules/Addons/...`), gönderimde `Client::sendSms`. WiseCP'nin kendi HTTP katmanı varsa `TransportInterface` ile sarılır.
- **OpenCart (3.x/4.x):** `extension/smsbayim` olay dinleyicileri (`catalog/model/checkout/order/addHistory/after`). Idempotency-Key `oc-{site}-{order_id}-{status}` biçimindedir (WooCommerce eklentisindeki gibi).

## Test

```bash
php tests/ClientTest.php
```

Testler sahte taşıyıcıyla çalışır, ağa çıkmaz.

## Lisans

MIT
