# Değişiklik günlüğü

Sürümler [Semantic Versioning](https://semver.org/lang/tr/) kurallarına uyar. Sürüm numarası git etiketinden (`v0.1.0`) okunur; `composer.json` içinde `version` alanı yoktur.

## 0.1.0 – 2026-12-14

- İlk sürüm: SMS gönderme, gönderim durumu, bakiye, OTP gönderme ve doğrulama.
- Idempotency-Key desteği, `ApiException` / `ConnectionException` hata sınıfları.
- Yalnızca HTTPS (yerel test sunucusu hariç); değiştirilebilir HTTP taşıyıcısı (`TransportInterface`).
