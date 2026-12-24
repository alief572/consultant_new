---
id: 1
type: feature
epic: activity-log
status: in_review
url:
source: docs/requests.md REQ-01; konsep dan urutan tahap disetujui user 23-12-2026
uc: []
depends_on: []
blocks: []
---

Tahap 1 Activity Log: tabel, helper, izin, halaman, dan Master Biaya sebagai percontohan.

## Context

Konsep: `docs/fr-nfr-activity-log.md`. Mockup: `ui-mockup/activity-log.html`.
User menyetujui keempat usulan (Q-01 sampai Q-04) pada 23-12-2026.

## Current State

- Belum ada tabel `activity_logs` di database lokal.
- Group yang ada hanya `admin` dan `users`; belum ada group manajemen.
- Submenu Settings tidak tampil untuk non-admin karena `permission_id` induknya 0 (`application/libraries/Menu_generator.php`), jadi menu dipasang di level utama.
- Master Biaya, Subcont Perusahaan, dan Tenaga Ahli menimpa `input_by` dan `input_date` saat update. Kolom `updated_by` dan `updated_date` sudah ada di ketiganya.

## Scope

- SQL idempoten: tabel `activity_logs`, izin `Activity_Log.View`, menu Activity Log.
- `write_log()` di `application/helpers/activity_log_helper.php`, dimuat lewat autoload.
- Modul `activity_log`: daftar dengan paginasi server, filter, detail, riwayat satu data.
- Master Biaya: catat Tambah, Ubah, Hapus; tombol Riwayat.
- Tiga master: update mengisi `updated_by` dan `updated_date`, bukan kolom pembuat.

Di luar cakupan: modul lain, pembuatan group manajemen, pemberian izin ke user, penghapusan otomatis, pemulihan pembuat yang sudah tertimpa.

## Verification

- [x] `php tests/ActivityLogTest.php`: membuat database sementara `uji_activity_log_*` lalu menghapusnya
- [x] Alur Master Biaya: tambah, ubah, hapus, dan rollback saat log gagal
- [x] SQL dijalankan dua kali tanpa duplikat
- [x] ERD dirender dan dilihat
- [ ] User mencoba alur Master Biaya dengan akun login
