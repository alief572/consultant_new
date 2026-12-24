# Checkpoint Activity Log

File ini dibaca pertama kali saat melanjutkan pekerjaan, dan diperbarui setiap kali satu langkah selesai. Rencana: [plan.md](plan.md).

## Posisi sekarang

- **Terakhir diperbarui:** 24-12-2026
- **Tahap aktif:** semua tahap (sampai 4B-3) selesai dikode, menunggu dicek user
- **Langkah berikutnya:** user cek 4A dan 4B, commit, pulihkan akun berpassword kosong, keputusan soal SweetAlert lama
- **Kode yang sudah diubah untuk issue 2:** `Kasbon_project.php`, `Approval_kasbon_project.php`, `Approval_kasbon_overbudget.php` dan modelnya, `activity_log_helper.php`, `Activity_log_model.php`, `tests/ActivityLog2ATest.php`, `.gitignore`, `Expense_report_project.php`, `Approval_expense_report_project.php`, `Expense_project_settlement.php`, `tests/ActivityLog2BTest.php`, `tests/ExpenseProjectSettlementIntegrationTest.php`, `Request_payment.php`, `Approval_request_payment.php`, `tests/ActivityLog2CTest.php`, `Penawaran.php`, `Approval_penawaran.php`, `tests/ActivityLog3ATest.php`, `Spk_penawaran.php`, empat `Approval_spk_*.php`, `edit_penawaran.php`, `edit_penawaran_non.php`, `tests/ActivityLog3BTest.php`, `Project_budgeting.php`, `Approval_project_budgeting.php`, `tests/ActivityLog3CTest.php`, `Master_lab_model.php`, `Master_tenaga_ahli.php` dan modelnya, `Master_subcont_perusahaan.php`, tiga `views/index.php` master itu, `tests/ActivityLog4ATest.php`, `tests/ActivityLogTest.php`
- **Commit:** belum ada (termasuk tahap 1)

## Keputusan

Disetujui user 23-12-2026 lewat persetujuan plan: kode tahap 1 dibiarkan; log gagal membatalkan transaksi (termasuk pembayaran); per tahap, dicek user sebelum lanjut; riwayat expense terpisah; bug `reject_kasbon` diperbaiki di 2A; controller pembayaran kembar ikut dicatat; data pribadi karyawan disensor.

**M-01 terjawab dari kode:** form approval dan pembayaran mengirim ke `request_payment/...`, jadi `Request_payment.php` adalah controller utama.

Masih terbuka: M-02 (modul tersembunyi yang masih dipakai) dan struktur tabel di server.

## Progres

| Tahap | Konsep | Mockup | Disetujui | Kode | Tes | Dicek user |
|---|---|---|---|---|---|---|
| 1 (issue 1) | selesai | selesai | ya | selesai | lolos | belum |
| 2A | selesai | selesai | ya | selesai | lolos 14/14, browser lolos | ya |
| 2B | selesai | selesai | ya | selesai | lolos 8/8 + settlement, browser lolos | ya |
| 2C | selesai | selesai | ya | selesai | lolos 13/13, browser lolos | ya |
| 3A | selesai | selesai | ya | selesai | lolos 6/6, browser lolos | ya |
| 3B | selesai | selesai | ya | selesai | lolos 8/8, browser lolos | ya |
| 3C | selesai | selesai | ya | selesai | lolos 5/5, browser lolos | ya |
| 4A-1 | selesai | selesai | ya | selesai | lolos 3/3, browser lolos | belum |
| 4A-2 | selesai | selesai | ya | selesai | lolos, browser lolos | belum |
| 4A-3 | selesai | selesai | ya | selesai | lolos 5/5, browser lolos | belum |
| 4B-1 | selesai | selesai | ya | selesai | lolos 6/6, browser lolos (2FA tidak diuji) | belum |
| 4B-2 | selesai | selesai | ya | selesai | lolos 5/5, browser lolos | belum |
| 4B-3 | selesai | selesai | ya | selesai | lolos 7/7, browser lolos | belum |

## Catatan untuk yang melanjutkan

- Database lokal sudah berisi tabel `activity_logs`, menu, dan izin dari tahap 1.
- Perubahan di `application/config/constants.php`, `application/config/database.php`, `.env`, `laravel/`, dan `load_env.php` bukan bagian pekerjaan ini. Jangan disentuh.
- Percobaan kode tahap 2 lama (bagian 2A dan 2B sudah dipakai) disimpan di scratchpad sesi (`cadangan-tahap2`, sementara dan bisa hilang). Bagian 2A sudah dipakai lagi dan direview. Bagian 2B dan 2C belum: review dulu sebelum dipakai, dan 2 tes alur bayar di sana pernah gagal.
- Helper yang dipakai ulang: `log_snapshot()` (tambah cabang jenis dokumen baru di sini) dan `log_perubahan()`. Ini pengganti `log_diff_items` yang disebut di plan.
- `approval_req_ovb` di Pengajuan dicatat sebagai Setujui, karena fungsinya menyetujui.
- `del_ovb_subcont_perusahaan` tidak ada di controller, jadi overbudget jenis itu tidak bisa dihapus dari aplikasi.
- Balasan `save_payment` memakai kunci `hasil`, bukan `save`. Periksa bentuk balasan tiap fungsi sebelum menulis tes.
- Tes yang membuka transaksi harus menutupnya sebelum menghapus database sementara, kalau tidak MySQL mengunci (metadata lock).

## Log pengerjaan

Terbaru di atas.

- 24-12-2026: 4B-2 dan 4B-3 selesai (dikerjakan dua agent paralel atas permintaan user, tanpa commit). T-02 dan T-03 diperbaiki. Semua tes lolos kecuali 2A dan 2C yang tidak bisa jalan (tabel `jurnal` lokal rusak). Uji browser lolos, data uji dibersihkan. TEMUAN BELUM DIPERBAIKI: layar Permissions dan Menus memakai `swal()` gaya lama, sehingga tombol Hapus tidak jalan dan layar tidak refresh sesudah Save; hapus laporan kunjungan tidak punya tombol; di lokal 288 baris `permissions.id_menu` menunjuk menu berjudul lain.
- 24-12-2026: konsep 4B disetujui (P-01 sampai P-04 sesuai usulan). T-01 diperbaiki (`Setting.php`: password hanya diganti bila diisi). 4B-1 selesai; `count($sukses)` di hapus akun ikut dibetulkan. Tes 4B1 6/6, tes lain lolos, uji browser lolos (tambah, edit, hak akses, hapus lewat POST karena daftar tidak punya tombol hapus). 2FA hanya tes otomatis. Lokal: 4 dari 108 akun aktif berpassword kosong, belum dipulihkan.
- 24-12-2026: konsep `docs/fr-nfr-activity-log-tahap-4b.md` dan mockup `ui-mockup/activity-log-tahap-4b.html` dibuat. Belum ada kode 4B. Temuan dari kode (belum dijalankan) T-01 sampai T-06; yang utama: edit akun tanpa mengisi password menyimpan password kosong.
- 24-12-2026: atas persetujuan user, simpan check point (Produk dan Aktifitas) kini hanya menulis check point; data aktifitas induk tidak lagi ditimpa. Tes 4A-3 5/5 dan uji browser lolos (harga, mandays, keterangan, unique_id tetap). Data uji dibersihkan.
- 24-12-2026: simpan check point diperbaiki atas permintaan user (`sha1(time() . microtime())`), plus koma harga dibuang (tanpa ini harga 1.000 tersimpan 1). Dicek di browser lewat form edit Produk. Sudah diputuskan, lihat catatan di atas: simpan check point juga menimpa aktifitas induk (harga, bobot, mandays dari baris produk) dan mengosongkan `keterangan`.
- 24-12-2026: 4A-3 selesai (`log_awal()`/`log_selesai()` untuk tabel MyISAM; controller Produk, Aktifitas, Kategori). Tes `ActivityLog4A3Test.php` 5/5, tes lain lolos, uji browser lolos, data uji dibersihkan. Temuan ((1) sudah diperbaiki, lihat catatan di atas): (1) simpan check point Produk dan Aktifitas error 500 di PHP 8 karena `time(microtime())`; (2) edit Produk menghapus rincian aktifitas walau validasi gagal (MyISAM); (3) git melacak `Master_kategori.php` dan `master_kategori.php` sekaligus, saat commit pastikan keduanya berisi sama.
- 24-12-2026: bug hapus alamat tagihan diperbaiki (`Master_customer.php`, query hapus dibatasi `id_customer`), atas permintaan user. Tes 4A lolos, dan gagal bila perbaikannya dilepas. Data lama yang sudah terhapus tidak dipulihkan (keputusan user). Menghapus semua alamat di form masih tidak menghapus apa pun (perilaku lama).
- 24-12-2026: 4A-2 selesai (`Master_customer.php`, `Customer_model.php`, cabang `customer` di `log_snapshot()`, `Activity_log_model.php`). Tes dan uji browser lolos, data uji dibersihkan. Temuan (sudah diperbaiki, lihat catatan di atas): simpan Customer yang punya alamat tagihan menghapus (soft delete) alamat tagihan SEMUA customer lain (`where_not_in` tanpa `id_customer`); di lokal satu simpan pada 20-10-2026 13:25:33 menghapus 31 baris milik 21 customer. Log hanya mencatat alamat customer yang disimpan.
- 24-12-2026: bug Harga Lab/SSC di form Edit Master Lab diperbaiki (`edit_data_lab.php`: nilai dikirim tanpa koma, `autoNumeric` yang memformat; sebelumnya nilai di bawah 1.000.000 terpotong, mis. 950.000 jadi 950). Dicek di browser pada 5 data lokal tanpa menyimpan. Data server belum dicek. 4A-2 menunggu user.
- 24-12-2026: uji browser 4A-1 lolos (tambah, ubah, hapus, Riwayat di tiga master; 9 catatan sesuai). Data uji dan lognya sudah dihapus. Temuan lama, belum diperbaiki: form Edit Master Lab menampilkan Harga Lab 950.000 sebagai 950 (`master_lab/views/edit_data_lab.php`); bila disimpan tanpa diketik ulang, harga ikut berubah.
- 24-12-2026: konsep 4A disetujui (P-01, P-03, P-04 sesuai usulan). 4A-1 selesai: tes 4A 3/3, tes tahap 1, 2B, 3A, 3B, 3C lolos. Jumlah catatan di `ActivityLogTest.php` disesuaikan (4 menjadi 6) karena Tenaga Ahli dan Subcont kini mencatat. Belum diuji di browser. Tes 2A dan 2C tidak bisa jalan: tabel lokal `db_consultant_new.jurnal` rusak (marked as crashed), belum diperbaiki.
- 24-12-2026: user menjawab P-02 (4A): data customer termasuk KTP tidak disensor. P-01, P-03, P-04 belum dijawab.
- 24-12-2026: 3C diterima. Konsep `docs/fr-nfr-activity-log-tahap-4a.md` dan mockup `ui-mockup/activity-log-tahap-4a.html` dibuat. Temuan: Master Employee dan Divisi hanya bisa dilihat; `employees` adalah view atas `users`; tabel produk, aktifitas, kategori MyISAM. Belum ada kode 4A.
- 24-12-2026: atas permintaan user, bug alasan tolak Project Budgeting diperbaiki (`approval.php`, `input[name=reject_reason]` menjadi `textarea`). Diverifikasi di browser dengan satu baris uji, lalu dihapus.
- 24-12-2026: 3B diterima. 3C selesai: tes 5/5, semua tes sebelumnya lolos. Uji browser: simpan, tolak, simpan ulang, setujui; hapus hanya tes otomatis (tidak ada tombolnya di daftar). Data uji dibersihkan. Temuan lama, belum diperbaiki: alasan tolak budgeting tidak tersimpan (`approval_project_budgeting/views/approval.php:992` membaca `input[name=reject_reason]`, fieldnya `textarea`).
- 24-12-2026: 3A diterima. Dua temuan 3A diperbaiki atas permintaan user: pilihan Medsos di form revisi penawaran (`checked` menjadi `selected`) dan teks popup revisi non konsultasi. 7 dari 42 penawaran Medsos di lokal sudah terlanjur kosong, semuanya masih ada di `kons_tr_penawaran_history`; belum dipulihkan.
- 24-12-2026: 3B selesai. Tes 8/8. Uji browser: buat SPK, tolak dan setujui Project Leader, revisi, Manager Sales, Direktur, hapus. Appr Sales & Konsultan hanya tes otomatis (Admin tidak punya employee_id). Lokal tidak punya `kons_tr_spk_komisi_log` (skrip `spk_penawaran/sql/edit_komisi.sql` belum dijalankan) dan `kons_tr_spk_non_kons*`, jadi ubah komisi dan SPK non konsultasi tidak bisa diuji di browser.
- 24-12-2026: konsep tahap 3 disetujui (P-01 sampai P-04 sesuai usulan). 3A selesai: tes 6/6, semua tes sebelumnya lolos, uji browser dua jenis penawaran. Nama item, customer, marketing, paket, dan company diterjemahkan dari ID; divisi tampil kode bila nama tidak tersimpan. Data uji dibersihkan termasuk tabel `_history` dan 2 file. Temuan lama: revisi penawaran mengosongkan "Detail informasi awal"; popup simpan revisi non konsultasi bertuliskan "will be deleted".
- 24-12-2026: 2C diterima. Konsep `docs/fr-nfr-activity-log-tahap-3.md` dan mockup `ui-mockup/activity-log-tahap-3.html` dibuat. Belum ada kode tahap 3.
- 24-12-2026: 2C selesai. Tes 2C 13/13, semua tes sebelumnya lolos. Uji browser: Finance setujui dan tolak, Direktur, bayar, posting jurnal, pengembalian expense. Perbaikan saat review cadangan: approve Direktur untuk expense umum dan bayar tanpa baris pengajuan sebelumnya tidak tercatat; status sesudah Finance jadi "Disetujui Finance". Penyusunan data log tetap di helper bersama (bukan model baru seperti tertulis di plan). Data uji dibersihkan, penghitung JV dikembalikan ke 693. Temuan lama, belum diperbaiki: tombol Approve di `request_payment/approval_payment` dan Submit di Payment Jurnal tidak jalan (SweetAlert gaya lama); Payment List error karena `coa_master` GL lokal tanpa kolom `kode_bank`; `approval_request_payment/approval_payment` 404.
- 24-12-2026: 2B selesai dan plan sisa tahapan disetujui. Tes 2B 8/8, 2A 14/14, tahap 1 dan settlement lolos. Uji browser: tambah, tolak, revisi, setujui, pengembalian (ajukan, tolak, ajukan ulang, verifikasi). Hapus laporan dan hapus bukti hanya diuji otomatis. Perbaikan saat review: nama item tambahan diambil dari baris pengajuan (`log_nama_item_kasbon()`), berkas `del_expense` dihapus sesudah commit. Data uji dibersihkan (KS-2026-00343, ER-2026-00069, 5 jurnal, 10 log, 3 file).
- 24-12-2026: uji browser 2A di lokal (database `db_consultant_new`), SPK 040/STM/MKT-SPK/IV/26. Tambah, ubah, tolak, setujui, hapus bukti, hapus pengajuan, serta overbudget ajukan, tolak, setujui, dan hapus tercatat benar (13 catatan). Label "Penolakan Finance" diganti "Status penolakan". Temuan di luar log: penghitung nomor `ms_generate` (database Sendigs lokal) tertinggal dari tabel pengajuan, sehingga Save gagal beberapa kali karena nomor ganda. Data uji sudah dibersihkan 24-12-2026 atas permintaan user (pengajuan, antrian bayar, overbudget, item budget, 13 baris log). Penghitung `ms_generate` tetap di posisi baru.

- 23-12-2026: 2A selesai. Log dipasang di Pengajuan, Appr Pengajuan, Appr Overbudget; `reject_kasbon` diperbaiki. Tes 2A 14/14, tes tahap 1 13/13. Belum dicoba di browser.
- 23-12-2026: daftar modul aktif, plan, dan checkpoint dibuat. Belum ada kode issue 2.
