# Konsep Activity Log Tahap 2: Pengajuan sampai Pembayaran

- **Versi:** draf 1, 23-12-2026
- **Status:** disetujui user 23-12-2026 lewat plan `pm/issues/2-activity-log-rollout/plan.md`, P-01 sampai P-05 memakai usulan. 2A sudah dibangun; 2B dan 2C belum.
- **Sumber permintaan:** `docs/requests.md` REQ-01 dan REQ-02
- **Konsep induk:** `docs/fr-nfr-activity-log.md`. Kebutuhan LOG-FR dan LOG-NFR di sana tetap berlaku; dokumen ini hanya menambah yang khusus tahap 2.
- **Mockup:** `ui-mockup/activity-log-tahap-2.html`
- **ERD:** tidak berubah. Tahap 2 memakai tabel `activity_logs` dari tahap 1.

| Penanda | Arti |
|---|---|
| `[REQ]` | Diminta atau disetujui user |
| `[KODE]` | Terbaca di kode atau database lokal pada 23-12-2026 |
| `[USULAN]` | Usulan analis, belum dinyatakan user |

---

## 1. Ringkasan

Tahap 2 mencatat perjalanan uang keluar: pengajuan dibuat, disetujui, dibayar, lalu dipertanggungjawabkan lewat expense report. Dari satu nomor dokumen, pembaca bisa melihat siapa yang mengubah nominal, siapa yang menyetujui, dan kapan dibayar.

```
Pengajuan ──> Appr Pengajuan ──> Appr Finance ──> Appr Direktur ──> Pembayaran ──> Payment Jurnal
    │                                                                    │
    └─ Overbudget ──> Appr Overbudget                                    v
                                                Expense Report ──> Appr Expense ──> Pengembalian sisa kasbon
```

Yang berubah bagi pengguna hanya satu: tombol **Riwayat** pada daftar. Form dan urutan persetujuan tetap sama.

## 2. Cakupan pencatatan

Nama modul mengikuti judul menu yang dilihat pengguna `[USULAN]`.

| Modul di log | Kejadian | Aksi | Letak di kode `[KODE]` |
|---|---|---|---|
| Pengajuan | Buat, ubah, hapus, untuk 6 jenis pengajuan | Tambah, Ubah, Hapus | `Kasbon_project.php`: `save_kasbon_*`, `update_kasbon_*`, `del_kasbon_*` |
| Pengajuan | Kirim untuk disetujui | Ajukan | `req_approval_kasbon`, `req_approve_kasbon` |
| Pengajuan | Hapus bukti penggunaan | Ubah | `del_bukti_penggunaan` |
| Pengajuan | Overbudget dibuat, dihapus | Ajukan, Hapus | `save_request_budget_*`, `del_ovb_*` |
| Appr Pengajuan | Keputusan atas pengajuan | Setujui, Tolak | `Approval_kasbon_project.php`: `approve_kasbon`, `reject_kasbon` |
| Appr Overbudget | Keputusan atas overbudget | Setujui, Tolak | `Approval_kasbon_overbudget.php`: `approve`, `reject` |
| Request Payment | Pembayaran diajukan | Ajukan | `Request_payment.php`: `save_request` |
| Appr Finance | Keputusan Finance | Setujui, Tolak | `save_approval_checker`, `reject_approval` |
| Appr Direktur | Keputusan Direktur | Setujui, Tolak | `save_approval`, `reject_approval` |
| Payment List | Pembayaran dicatat | Bayar | `save_payment` |
| Payment Jurnal | Jurnal pembayaran diposting | Ubah | `jurnal_save` |
| Expense Report Project | Buat (langsung terkirim), ubah, kirim ulang, hapus | Tambah, Ubah, Ajukan, Hapus | `Expense_report_project.php` |
| Appr Expense Report | Keputusan atas expense | Setujui, Tolak | `Expense_project_settlement.php` (alur baru) dan `Approval_expense_report_project.php` (alur lama) |
| Pengembalian Kasbon | Bukti dikirim, diverifikasi, ditolak | Ajukan, Setujui, Tolak | `submitReturn`, `verifyReturn` |
| Approval Pengembalian Expense | Keputusan pengembalian | Setujui, Tolak | `approve_pengembalian_expense`, `reject_pengembalian_expense` |

**Tidak dicatat:** membuka, mencari, mencetak, dan mengekspor data; serta tombol Paid lama (`paid_kasbon_*`), lihat T-03.

## 3. Kebutuhan fungsional tambahan

| ID | Kebutuhan | Sumber |
|---|---|---|
| LOG2-FR-01 | Setiap kejadian pada bagian 2 menghasilkan satu catatan per dokumen. Bila satu tombol memproses beberapa dokumen, setiap dokumen mendapat catatannya sendiri. | `[USULAN]` |
| LOG2-FR-02 | Perubahan item ditulis per item: `Item Hotel: 2 x 300.000 = 600.000` menjadi `3 x 300.000 = 900.000`. Item yang tidak berubah tidak ditampilkan, walaupun aplikasi menghapus dan menulis ulang semua baris saat menyimpan. | LOG-FR-04, `[KODE]` |
| LOG2-FR-03 | Dua item bernama sama dibedakan dengan nomor, misalnya "Hotel" dan "Hotel (2)". | `[USULAN]` |
| LOG2-FR-04 | Pergantian pemohon tercatat dengan nama lama dan baru, karena form ubah bisa menggantinya. | `[KODE]` |
| LOG2-FR-05 | Setiap Tolak menyertakan alasan yang diisi penolak. | LOG-FR-05 |
| LOG2-FR-06 | Persetujuan dan pembayaran dicatat pada nomor dokumen asalnya, bukan nomor pembayaran. Riwayat satu pengajuan jadi berisi semua langkah sampai dibayar. | `[USULAN]`, P-03 |
| LOG2-FR-07 | Tombol Riwayat ada di daftar Pengajuan, Overbudget, Expense Report, Appr Pengajuan, Appr Overbudget, dan Appr Expense Report, hanya untuk pengguna yang punya izin `Activity_Log.View`. | LOG-FR-08, LOG-FR-09 |
| LOG2-FR-08 | Detail mengelompokkan perubahan: Data dokumen, Rincian item, Pembayaran. Kelompok tanpa perubahan tidak tampil. | `[USULAN]` |

## 4. Kebutuhan non-fungsional tambahan

| ID | Kategori | Kebutuhan |
|---|---|---|
| LOG2-NFR-01 | Integritas | Log yang gagal disimpan membatalkan simpan, persetujuan, atau pembayaran (LOG-NFR-01). Pengguna melihat pesan gagal dan bisa mencoba lagi. |
| LOG2-NFR-02 | Tulisan yang tidak bisa dibatalkan | Tabel `jurnal` dan `japh` memakai MyISAM, dan data ke Sendigs lewat koneksi lain. Log harus berhasil **sebelum** keduanya ditulis. |
| LOG2-NFR-03 | Berkas bukti | File bukti dihapus dari disk setelah database berhasil. Sekarang file dihapus lebih dulu, sehingga bukti hilang bila penyimpanan gagal. |
| LOG2-NFR-04 | Perilaku lama | Hitungan, status, dan urutan persetujuan tidak berubah. Perubahan perilaku hanya LOG2-NFR-01 sampai 03. |
| LOG2-NFR-05 | Kinerja daftar | Izin tombol Riwayat diperiksa sekali per permintaan, bukan per baris. |

## 5. Temuan di kode yang perlu diketahui

| ID | Temuan `[KODE]` | Dampak | Usulan |
|---|---|---|---|
| T-01 | `reject_kasbon` mengisi kolom `updated_at` (`Approval_kasbon_project.php:1251`) yang tidak ada di `kons_tr_req_kasbon_project` lokal, dan kegagalannya tidak diperiksa. | Di database lokal, status permintaan tidak ikut berubah, tetapi layar menampilkan berhasil. Server belum diperiksa. | P-04 |
| T-02 | Ada dua controller pembayaran: `Request_payment` dan `Approval_request_payment`. Tombol simpan di layar approval memanggil `request_payment/...`, tetapi alamat di controller satunya masih hidup. | Bila hanya satu yang dicatat, pemanggilan langsung ke yang lain tidak meninggalkan jejak. | P-05 |
| T-03 | `paid_kasbon_*` (`Kasbon_project.php:7336` sampai `7388`) memakai kolom `id_kasbon_*` yang tidak ada di database lokal. | Fungsi ini gagal bila dipanggil. | Tidak dicatat. Perbaikannya di luar tahap ini. |
| T-04 | Satu pengajuan bisa punya lebih dari satu expense report, contohnya di data lokal. Hapus dan ajukan alur lama memproses semuanya sekaligus. | Satu klik bisa mengubah beberapa dokumen. | LOG2-FR-01 |
| T-05 | Tes lama `ExpenseProjectViewsTest` sudah gagal sebelum pekerjaan ini. | Tidak bisa dipakai sebagai penanda kerusakan baru. | Dilaporkan saja |

## 6. Risiko

| Risiko | Penanganan |
|---|---|
| Kesalahan pada modul uang keluar menghentikan transaksi | Dibagi menjadi tiga bagian (bagian 7), masing-masing dicek user sebelum lanjut |
| Tabel log belum ada di server saat kode naik, sehingga semua simpan ditolak | SQL tahap 1 dijalankan lebih dulu. Ini syarat wajib sebelum deploy. |
| Database lokal berbeda dari server | Bandingkan struktur tabel yang disentuh sebelum deploy |

## 7. Pembagian pengerjaan `[USULAN]`

| Bagian | Isi | File aplikasi yang akan diubah |
|---|---|---|
| 2A | Pengajuan, Overbudget, dan persetujuannya | `Kasbon_project.php`, `Approval_kasbon_project.php`, `Approval_kasbon_overbudget.php` dan modelnya |
| 2B | Expense Report, persetujuannya, pengembalian kasbon | `Expense_report_project.php`, `Approval_expense_report_project.php`, `Expense_project_settlement.php` |
| 2C | Request Payment, Finance, Direktur, pembayaran, jurnal | `Request_payment.php`, `Approval_request_payment.php` |

Bagian 2A juga menambah fungsi di `activity_log_helper.php` dan istilah layar di `Activity_log_model.php`, yang dipakai ulang oleh 2B dan 2C.

**Kriteria terima tiap bagian:** semua kejadian di bagian 2 menghasilkan catatan yang benar; log yang sengaja digagalkan membatalkan data; tes berjalan di database sementara; user mencoba alurnya dengan akun login.

## 8. Pertanyaan untuk user

| ID | Pertanyaan | Usulan |
|---|---|---|
| P-01 | Bila log gagal disimpan, apakah pembayaran juga dibatalkan? | Ya, sama dengan aturan umum. Akibatnya, gangguan pada tabel log menghentikan pembayaran. |
| P-02 | Dikerjakan per bagian (2A, 2B, 2C) atau sekaligus? | Per bagian, mulai dari 2A |
| P-03 | Riwayat pengajuan memuat expense report-nya juga, atau terpisah? | Terpisah. Expense punya nomor sendiri dan tombol Riwayat sendiri. |
| P-04 | T-01 diperbaiki bersama tahap 2? | Ya, setelah struktur tabel di server dicek, karena layar penolakannya sama |
| P-05 | Controller pembayaran duplikat ikut dicatat? | Ya, selama alamatnya masih bisa dipanggil |

## 9. Riwayat perubahan

| Versi | Tanggal | Perubahan |
|---|---|---|
| draf 1 | 23-12-2026 | Analisis tujuh controller dan satu library, cakupan pencatatan, temuan, dan mockup |
