---
id: 8
type: feature
epic: account-security
status: in_review
url:
source: docs/requests.md REQ-07
uc: []
depends_on: []
blocks: []
---

Semua user wajib ganti password saat fitur aktif, lalu setiap 3 bulan, dengan aturan isi password.

## Context

Kebutuhan, aturan, risiko, dan kriteria terima ada di `docs/fr-nfr-password-expiry.md`. Mockup ada di `ui-mockup/password-expiry.html`.

Keputusan user 02-01-2027:

- Minimal 8 karakter, bukan harus pas 8.
- Password dari admin langsung berlaku 3 bulan.
- Password baru cukup berbeda dari yang sedang dipakai.
- Migrasi dijalankan di database lokal dulu.

## Current State

- `application/core/Admin_Controller.php` memeriksa login dan 2FA di setiap request. Pemeriksaan masa berlaku ditaruh setelahnya.
- `application/modules/users/controllers/Setting.php`, `save_user()`, adalah satu-satunya tempat password ditulis.
- `application/modules/users/models/Users_model.php`, `simpan_2fa()`, sudah punya pola transaksi dan log yang akan ditiru.
- `application/libraries/MY_Form_validation.php` sudah punya rule tambahan `unique`.
- Tabel `users` belum punya kolom tanggal ganti password.

## Scope

### Tahap 1: konsep
Dokumen dan mockup di `specs/`. Berhenti untuk persetujuan user.

### Tahap 2: migrasi lokal
1. Perbarui tabel `users` di `docs/diagrams/erd.drawio`.
2. Buat `application/modules/users/sql/password_expiry.sql`:
   ```sql
   ALTER TABLE `users` ADD COLUMN `password_changed_at` DATETIME NULL DEFAULT NULL AFTER `password`;
   ```
   Rollback: `ALTER TABLE users DROP COLUMN password_changed_at;`
3. Jalankan hanya di `localhost`, database `db_consultant_new`, setelah memastikan kolomnya belum ada.

### Tahap 3: kode
Daftar file ada di bagian 7 konsep.

- `password_kuat` di `MY_Form_validation` dipakai form user dan form admin.
- `password_kedaluwarsa($user)` dan `simpan_password($id, $password)` di `Users_model`.
- `Users::ganti_password()` memeriksa login, OTP, password lama, lalu aturan password baru.
- `Setting::save_user()` mengisi `password_changed_at` hanya saat password ditulis.

### Di luar cakupan
Migrasi dan rilis di server, serta semua butir "Tidak termasuk" di bagian 3 konsep.

## Verification

Tahap 1:
- [x] Mockup dibuka pada ukuran desktop dan HP, dan semua tampilannya dicoba
- [x] `tracker.yaml` terbaca dan `context/lint.py` dijalankan
- [x] Konsep dan mockup disetujui user

Tahap 2:
- [x] Kolom ada, jumlah user tidak berubah, dan semua nilainya kosong
- [x] ERD dirender dan dilihat

Tahap 3:
- [x] `C:\xampp\php\php.exe tests/PasswordExpiryTest.php`, memakai database sementara di localhost
- [x] `C:\xampp\php\php.exe tests/DashboardSecurityTest.php`, untuk memastikan 2FA tidak rusak
- [x] `php -l` pada semua file PHP yang diubah
- [ ] Kriteria terima di bagian 8 konsep dicek user
