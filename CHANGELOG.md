# Değişiklik günlüğü

Sürümler [Semantic Versioning](https://semver.org/lang/tr/) kurallarına uyar. Sürüm numarası git etiketinden (`v0.1.0`) okunur; `composer.json` içinde `version` alanı yoktur.

## 0.1.1 – YAYIMLANMADI (v0.1.1 etiketinden önce bu başlıktaki "YAYIMLANMADI" yerine yayın tarihini YYYY-AA-GG biçiminde yazın)

- Düzeltme: `ApiException::isDefinitive()` artık `409 idempotency_in_progress` için `false` döner. API bu kodu "istek hâlâ işleniyor; kısa süre sonra tekrar deneyin" anlamında döndürür; önceki sürüm onu kesin ret sayıyordu ve çağıran, gönderimin sonucunu almak yerine işi bırakabiliyordu. Genel API değişmedi.
- `Client::VERSION` (User-Agent) 0.1.1.

## 0.1.0 – 2026-12-14

- İlk sürüm: SMS gönderme, gönderim durumu, bakiye, OTP gönderme ve doğrulama.
- Idempotency-Key desteği, `ApiException` / `ConnectionException` hata sınıfları.
- Yalnızca HTTPS (yerel test sunucusu hariç); değiştirilebilir HTTP taşıyıcısı (`TransportInterface`).
