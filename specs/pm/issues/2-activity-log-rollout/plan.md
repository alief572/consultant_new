---
id: 2
type: feature
epic: activity-log
status: in_progress
url:
source: docs/requests.md REQ-04
uc: []
depends_on: [1]
blocks: []
---

Penerapan Activity Log ke 28 modul aktif yang belum mencatat, bertahap 2A sampai 4B. Disetujui user 23-12-2026.

Posisi pengerjaan terakhir ada di [checkpoint.md](checkpoint.md). Baca itu dulu.

## Context

Tahap 1 sudah menyediakan tabel `activity_logs`, `write_log()`, halaman Activity Log, dan contoh di Master Biaya. 28 modul aktif lain belum mencatat apa pun. Plan ini merinci pemasangannya, supaya setiap simpan, ubah, hapus, approve, tolak, dan bayar otomatis muncul di Activity Log.

Daftar modul: `specs/docs/daftar-modul-activity-log.md`. Konsep: `specs/docs/fr-nfr-activity-log.md` dan `-tahap-2.md`.

## Keputusan yang dipakai (menyetujui plan berarti setuju ini)

- Kode tahap 1 dibiarkan dan jadi dasar.
- Log gagal disimpan: transaksinya ikut batal, termasuk pembayaran.
- Dikerjakan per tahap. Tiap tahap selesai dan dicek user sebelum lanjut.
- Tahap 3, 4A, 4B: konsep dan mockup dibuat dan disetujui dulu, baru kode.
- Riwayat expense terpisah dari pengajuan. Persetujuan dan pembayaran dicatat pada nomor dokumen asal.
- Bug `reject_kasbon` (kolom `updated_at` tidak ada) diperbaiki di 2A setelah struktur server dicek.
- NIK, nomor rekening, dan data pribadi serupa di Master Employee disensor di log.

## Koreksi terhadap dokumen sebelumnya

Layar approval dan pembayaran (termasuk yang di `approval_request_payment`) mengirim form ke `request_payment/...`. Contoh: `approval_request_payment/views/detail_approve.php:482`, `list_payment.php:127`. Jadi controller pembayaran utama adalah `request_payment/controllers/Request_payment.php`, bukan `Approval_request_payment.php` seperti usul M-01. `Approval_request_payment.php` tetap dipasang karena `jurnal_save` dan pengembalian expense memakai `active_controller`, dan alamat lainnya masih bisa dipanggil.

## Pola di setiap fungsi

1. `trans_begin()` bila belum ada.
2. Baca data lama sebelum ditulis (header dan item).
3. Simpan seperti biasa.
4. `write_log(module, action, description, data, ref_table, ref_id, ref_no)` dari `application/helpers/activity_log_helper.php`, sebelum commit.
5. Gagal log atau `trans_status()` false: `trans_rollback()`, balas gagal dengan bentuk balasan milik fungsi itu (`save`, `status`, atau `hasil`, tidak seragam).
6. Tulisan ke `jurnal`/`japh` (MyISAM) dan Sendigs dipindah setelah log berhasil.
7. `unlink()` berkas dipindah setelah commit.
8. Hitungan, status, dan urutan persetujuan tidak diubah.

Contoh pola: `application/modules/master_biaya/controllers/Master_biaya.php`. Tombol Riwayat meniru `master_biaya/views/index.php`, hanya tampil bila `has_permission('Activity_Log.View')`.

## Tahap 2A: Pengajuan dan Overbudget

Tambah dulu di helper: `log_diff_items($lama, $baru, $kunci, $format)` yang menghasilkan `detail_changes` per item (dipakai ulang 2B, 2C, 3). Item bernama sama diberi nomor. Istilah layar ditambahkan di `Activity_log_model.php`.

| File | Fungsi | Aksi |
|---|---|---|
| `kasbon_project/.../Kasbon_project.php` | `save_kasbon_*` (6), `update_kasbon_*` (6), `del_kasbon_*` (6) | Tambah, Ubah, Hapus |
| sama | `req_approval_kasbon`, `req_approve_kasbon`, `approval_req_ovb` | Ajukan |
| sama | `save_request_budget_*` (6), `del_ovb_*` (5) | Ajukan, Hapus |
| sama | `del_bukti_penggunaan`, `_upload_bukti_penggunaan` | Ubah |
| `Approval_kasbon_project.php` | `approve_kasbon`, `reject_kasbon` | Setujui, Tolak |
| `Approval_kasbon_overbudget.php` | `approve` (termasuk `_auto_inject_ovb_custom`), `reject` | Setujui, Tolak |

Fungsi keluarga `save_*` dan `update_*` berpola sama, jadi data log disusun lewat satu fungsi privat per keluarga. `paid_kasbon_*` tidak dipasang (kolomnya tidak ada).

## Tahap 2B: Expense Report

| File | Fungsi | Aksi |
|---|---|---|
| `Expense_report_project.php` | `save_expense_report`, `update_expense_report_subcont`, `req_approval`, `req_app`, `del_expense`, `del_bukti_penggunaan`, `del_bukti_pengembalian` | Tambah, Ubah, Ajukan, Hapus |
| `libraries/Expense_project_settlement.php` | `approve`, `reject`, `submitReturn`, `verifyReturn` | Setujui, Tolak, Ajukan |
| `Approval_expense_report_project.php` | `approve_expense_report`, `reject_expense_report` (alur lama) | Setujui, Tolak |

Library punya transaksi sendiri (`transaction()`, melempar `RuntimeException`). `write_log()` dipanggil di dalam closure itu dan melempar bila gagal. Pastikan satu kejadian tidak tercatat dua kali lewat controller dan library. Tes settlement perlu memuat helper dan tabel `activity_logs`.

## Tahap 2C: Pembayaran

`Request_payment.php` dan `Approval_request_payment.php`: `save_request` (Ajukan), `save_approval_checker`, `save_approval` (Setujui), `reject_approval` (Tolak), `save_payment` (Bayar), `jurnal_save` (Ubah), `approve_pengembalian_expense`, `reject_pengembalian_expense`.

Penyusunan data log ditaruh di satu model bersama di modul `activity_log`, supaya dua controller kembar tidak menyalin kode. Satu klik yang memproses banyak dokumen menghasilkan satu catatan per dokumen.

## Tahap 3: Penjualan

| Modul | Fungsi | Aksi |
|---|---|---|
| `penawaran` | `save_`, `update_`, `del_`, `deal_penawaran` dan versi non konsultasi | Tambah, Ubah, Hapus, Setujui |
| `approval_penawaran` | `approve_`, `reject_penawaran` dan versi non konsultasi | Setujui, Tolak |
| `spk_penawaran` | `save_`, `update_spk_penawaran`, `del_spk`, `update_komisi`, versi non konsultasi | Tambah, Ubah, Hapus |
| 4 modul `approval_spk_*` | `approve_spk`, `reject_spk` | Setujui, Tolak |
| `project_budgeting` | `save_budgeting`, `del_spk_budgeting` | Ubah, Hapus |
| `approval_project_budgeting` | `save_budgeting`, `del_spk_budgeting`, `approve_budget`, `reject_budget` | Ubah, Hapus, Setujui, Tolak |

Semua sudah memakai transaksi. Log komisi lama (`kons_tr_spk_komisi_log`) tetap berjalan.

## Tahap 4A: Master data

| Modul | Fungsi | Perlu ditambah transaksi |
|---|---|---|
| `master_tenaga_ahli`, `master_subcont_perusahaan` | `save_biaya`, `del_biaya` | Tidak |
| `master_lab` | `save_lab`, `del_lab` di `Master_lab_model.php` | Tidak |
| `master_konsultasi` | `konsultasi_new/edit/delete`, `delete_konsultasi`, `aktifitas_*` | Sebagian |
| `master_aktifitas` | `aktifitas_new/edit/delete`, `delete_aktifitas`, `*check_point`, `cpoint_delete_*` | Sebagian |
| `master_kategori` | `kategori_new/edit`, `save_new/edit_kategori`, `delete_kategori` | Sebagian |
| `master_customer` | `add`, `delete` | Tidak |
| `employees` | `add`, `edit`, `delete` (termasuk `family`, `educational`) | Ya |
| `divisions` | `add`, `edit`, `delete` | Ya |

`employees` dan `divisions` memakai kode lama (`getAcccesmenu`, `master_model`, rujukan `hr_sentral.divisions`). Sebelum dipasang, pastikan layarnya masih jalan dan database tujuannya benar; bila rusak, dilaporkan, tidak diperbaiki diam-diam.

## Tahap 4B: Akses dan lainnya

| Modul | Fungsi |
|---|---|
| `users` | `Setting.php`: hapus di `index`, `save_user`, `save_permission`; `Users.php`: `setup_2fa`, `reset_2fa` |
| `permissions` | `edit`, `save_data_permissions`, `hapus_Permissions` |
| `menus` | `edit`, `save_data_Menus`, `hapus_Menus` |
| `laporan_kunjungan` | `save`, `update`, `delete`, `update_action_plan_status`, `toggle_*`, `update_improvement_hasil` |

Password, token, dan `ga_secret` wajib tersensor, diuji khusus. Login dan logout tidak dicatat (Q-04).

## Verification (tiap tahap)

- `/c/xampp/php/php.exe -l` pada setiap file yang diubah.
- Struktur tabel yang disentuh diperiksa sebelum kode diubah.
- Tes baru `tests/ActivityLog<Tahap>Test.php` di database sementara `uji_activity_log_*` (pengecualian di `.gitignore`): setiap aksi menghasilkan catatan benar; log yang digagalkan membatalkan data; database uji dihapus di akhir.
- `/c/xampp/php/php.exe tests/ActivityLogTest.php` tetap lolos.
- 2B dan 2C: `tests/ExpenseProjectSettlementIntegrationTest.php` tetap lolos.
- User mencoba alurnya dengan akun login, lalu membuka Activity Log.

## Pencatatan progres

Setelah disetujui: salin rincian ini ke `specs/pm/issues/2-activity-log-rollout/plan.md`, perbaiki usul M-01 dan jawaban di `checkpoint.md`, lalu mulai 2A. `checkpoint.md` diperbarui tiap langkah selesai. Tidak ada commit kecuali diminta. File `constants.php`, `database.php`, `.env`, `laravel/`, `load_env.php` tidak disentuh.

Sebelum naik ke server: jalankan `application/modules/activity_log/sql/activity_log.sql`, bandingkan struktur tabel, beri izin `Activity_Log.View`.
