# Değişiklik günlüğü

Sürümler [Semantic Versioning](https://semver.org/lang/tr/) kurallarına uyar. Sürüm numarası git etiketinden (`v0.1.0`) okunur; `composer.json` içinde `version` alanı yoktur.

## 0.2.0 – yayımlanmadı

- Yeni: `listSms()` (`GET /sms`; `limit`, `before`, `status` süzgeçleri), `cancelSms()` (`POST /sms/{id}/cancel`), `getSenders()` (`GET /senders`) ve `Client::SMS_STATUSES`.
- Gövdesiz `POST` isteği `Content-Length: 0` başlığıyla gider.
- Gönderim kimliği denetimi sıkılaştı: sonunda satır sonu olan kimlik de istek atılmadan reddedilir.
- Belge: anahtar yetkileri, planlı gönderimin iptali ve sayfalama.
- Mevcut metotların imzası ve davranışı değişmedi; 0.1.x kodu değişiklik istemeden çalışır.

## 0.1.1 – 2026-12-17

- Düzeltme: `ApiException::isDefinitive()` artık `409 idempotency_in_progress` için `false` döner. API bu kodu "istek hâlâ işleniyor; kısa süre sonra tekrar deneyin" anlamında döndürür; önceki sürüm onu kesin ret sayıyordu ve çağıran, gönderimin sonucunu almak yerine işi bırakabiliyordu. Genel API değişmedi.
- `Client::VERSION` (User-Agent) 0.1.1.

## 0.1.0 – 2026-12-14

- İlk sürüm: SMS gönderme, gönderim durumu, bakiye, OTP gönderme ve doğrulama.
- Idempotency-Key desteği, `ApiException` / `ConnectionException` hata sınıfları.
- Yalnızca HTTPS (yerel test sunucusu hariç); değiştirilebilir HTTP taşıyıcısı (`TransportInterface`).
