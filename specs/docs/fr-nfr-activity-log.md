# Konsep Modul Activity Log: Kebutuhan Fungsional dan Non-Fungsional

- **Versi:** 1.0, 23-12-2026
- **Status:** disetujui user 23-12-2026. Tahap 1 sudah dibangun, menunggu pengecekan user. Rencana: `pm/issues/1-activity-log/plan.md`. Konsep rinci tahap 2: `docs/fr-nfr-activity-log-tahap-2.md`, menunggu persetujuan.
- **Sumber permintaan:** `docs/requests.md` REQ-01
- **Mockup:** `ui-mockup/activity-log.html`
- **Referensi:** modul Activity Log Labmania, di repo terpisah. Daftar file ada di `context/files/labmania-activity-log.txt`.
- **ERD:** `docs/diagrams/erd.drawio`

| Penanda | Arti |
|---|---|
| `[REQ]` | Diminta user pada 23-12-2026 |
| `[LAB]` | Pola yang sudah dipakai di Labmania |
| `[KODE]` | Kondisi yang terbaca di kode atau dump skema project ini |
| `[USULAN]` | Usulan analis, belum dinyatakan user |

Penomoran memakai awalan **LOG-**, sama dengan Labmania, supaya kedua project mudah dibandingkan.

---

## 1. Ringkasan

Setiap perubahan data di aplikasi dicatat: siapa, kapan, modul apa, aksi apa, nomor data berapa, dan isi sebelum serta sesudahnya. Catatan dibaca lewat satu menu **Activity Log**, atau lewat tombol **Riwayat** pada satu baris data.

```
Simpan / ubah / hapus / setujui / tolak di modul mana pun
   ├─ data modul tersimpan
   └─ write_log() menulis ke activity_logs   (transaksi yang sama)
                    │
                    ├─ menu Activity Log: semua catatan
                    └─ tombol Riwayat: catatan satu data
```

## 2. Kondisi sekarang

Angka di bawah adalah hitungan pola pemanggilan di kode (`insert`, `update`, `delete`, dan versi batch) pada 23-12-2026. Kode yang dikomentari ikut terhitung, jadi baca sebagai ukuran pekerjaan, bukan angka pasti.

| Temuan | Bukti | Akibat |
|---|---|---|
| Modul transaksi hampir tidak punya log. | Penawaran 26 titik tulis, SPK 28, Project Budgeting 13, Kasbon Project 75, Expense Report 21: tidak ada pemanggilan log. | Perubahan nilai atau status tidak bisa ditelusuri ke orangnya. |
| Ada dua log lama dengan bentuk berbeda. | `history()` di `application/helpers/app_helper.php:653` menulis ke `histories`; `simpan_aktifitas()` di baris 220 menulis ke `log_aktifitas`. | Keduanya hanya menyimpan keterangan, tanpa isi sebelum dan sesudah. |
| Tidak ditemukan halaman untuk membaca kedua log itu. | Modul `aktifitas` hanya berisi folder `models`. | Log yang ada hanya bisa dibaca lewat database. |
| SPK sudah punya log khusus komisi. | `update_komisi()` di `Spk_penawaran.php` menulis `data_lama`, `data_baru`, `alasan` ke `kons_tr_spk_komisi_log`. | Polanya sudah benar, tetapi hanya untuk komisi. |
| Data pembuat hilang saat data diubah. | Master Biaya, Master Subcont Perusahaan, dan Master Tenaga Ahli mengisi ulang `input_by` dan `input_date` pada cabang update. | Setelah diedit, pembuat asli tidak diketahui lagi. |

## 3. Yang diambil dari Labmania dan yang disesuaikan

Diambil: tujuh argumen `write_log()`, format `old` / `new` / `detail_changes`, perbandingan yang mengabaikan `0` dengan `0.00`, filter, detail sebelum dan sesudah, serta tombol riwayat per data.

| Di Labmania CI3 | Di sini | Alasan |
|---|---|---|
| `ref_id` dipaksa menjadi angka | `ref_id` berupa teks | ID di sini `varchar(100)`, misalnya `001/STM/MKT-SPK/XII/26`. Bila dipaksa menjadi angka, nilainya menjadi `1` dan menunjuk data yang salah. |
| Pengguna tidak dikenal dicatat sebagai user 1 | `created_by` dikosongkan dan tampil "Sistem" | Mencatat orang yang salah lebih buruk daripada tidak mencatat nama. |
| Daftar dibatasi 100 catatan | Paginasi di server, seperti daftar master yang sudah ada | Catatan ke-101 tidak bisa dibuka lewat daftar. |
| Filter memakai `DATE(created_date)` | Rentang `>= awal` dan `< akhir + 1 hari` | Fungsi pada kolom membuat indeks tidak terpakai. |
| Password dan token hanya disaring di versi Laravel | Disaring sebelum disimpan | Tabel `users` menyimpan `password` dan `ga_secret`. |
| Tabel bernama `logs` | Tabel bernama `activity_logs` | `db_sendigs_ss` sudah punya `logs` dengan kolom berbeda. Aplikasi ini memakai kedua database. |

## 4. Use case

| Kode | Use case | Aktor | Alur singkat | Hasil |
|---|---|---|---|---|
| UC-LOG-01 | Melihat Activity Log | Pengguna dengan izin `Activity_Log.View` | Buka menu, saring atau cari, buka Detail | Daftar perubahan dan isi sebelum serta sesudah |
| UC-LOG-02 | Melihat riwayat satu data | Sama | Klik Riwayat pada baris data | Activity Log yang hanya berisi data tersebut |

Pencatatan bukan use case karena tidak ada langkah yang dilakukan pengguna. Pencatatan diatur sebagai kebutuhan LOG-FR-01.

## 5. Kebutuhan fungsional

| ID | Kebutuhan | Sumber |
|---|---|---|
| LOG-FR-01 | Sistem mencatat setiap aksi yang mengubah data: **Tambah, Ubah, Hapus, Ajukan, Setujui, Tolak, Revisi, Bayar**. Membuka dan mencari data tidak dicatat. | `[REQ]`, daftar aksi `[USULAN]` |
| LOG-FR-02 | Setiap catatan memuat waktu, pengguna, modul, aksi, nomor data, keterangan, alamat IP, dan isi perubahan. | `[LAB]` |
| LOG-FR-03 | **Ubah** menyimpan hanya field yang berubah. **Tambah** menyimpan isi awal. **Hapus** menyimpan isi terakhir. | `[LAB]` |
| LOG-FR-04 | Perubahan pada baris rincian (aktivitas penawaran, item kasbon, item expense) dicatat per baris dengan nama itemnya. | `[LAB]` |
| LOG-FR-05 | **Tolak** dan **Revisi** menyertakan alasan yang diisi pengguna, bila form modul tersebut memintanya. | `[USULAN]` |
| LOG-FR-06 | Menu **Activity Log** menampilkan catatan terbaru di atas, dengan filter modul, aksi, pengguna, rentang tanggal, dan pencarian nomor data atau keterangan. | `[LAB]` |
| LOG-FR-07 | **Detail** menampilkan tabel Field, Sebelum, Sesudah. Nama kolom dan kode status diterjemahkan ke istilah layar, misalnya `grand_total` menjadi "Total". Field tanpa terjemahan tampil dengan nama kolomnya. | `[LAB]`, terjemahan `[USULAN]` |
| LOG-FR-08 | Tombol **Riwayat** pada daftar data membuka Activity Log yang tersaring ke data itu, dengan tombol untuk kembali ke semua catatan. | `[LAB]` |
| LOG-FR-09 | Menu dan tombol Riwayat hanya muncul untuk pengguna dengan izin `Activity_Log.View`. Server juga menolak akses langsung lewat alamat. Group 1 selalu lolos karena aturan `Auth::is_admin()` yang sudah ada. | `[LAB]`, `[KODE]` |
| LOG-FR-10 | Aplikasi tidak menyediakan cara mengubah atau menghapus catatan. | `[LAB]` |

## 6. Data

Tabel baru `activity_logs` di `db_consultant_new`:

| Kolom | Tipe | Isi |
|---|---|---|
| `id` | BIGINT UNSIGNED, AUTO_INCREMENT, PK | Nomor catatan |
| `module` | VARCHAR(100) | Nama modul di layar, misalnya "Kasbon Project" |
| `action` | VARCHAR(30) | Aksi pada LOG-FR-01 |
| `description` | VARCHAR(255) | Keterangan singkat |
| `ref_table` | VARCHAR(100), boleh kosong | Tabel asal |
| `ref_id` | VARCHAR(100), boleh kosong | Kunci utama data, selalu sebagai teks |
| `ref_no` | VARCHAR(100), boleh kosong | Nomor atau nama yang dikenal pengguna |
| `data` | LONGTEXT, boleh kosong | JSON `old`, `new`, `detail_changes` |
| `created_by` | INT, boleh kosong | `users.id_user`; kosong berarti Sistem |
| `created_date` | DATETIME | Waktu server |
| `ip_address` | VARCHAR(45), boleh kosong | Cukup untuk IPv6 |

Indeks: (`created_date`), (`module`, `created_date`), (`ref_table`, `ref_id`), (`created_by`, `created_date`).

Tabel `histories`, `log_aktifitas`, dan `kons_tr_spk_komisi_log` tidak diubah, dihapus, atau dipindahkan. Isi lamanya tidak muncul di menu baru.

## 7. Kebutuhan non-fungsional

| ID | Kategori | Kebutuhan |
|---|---|---|
| LOG-NFR-01 | Integritas | `write_log()` dipanggil sebelum `trans_commit()` pada koneksi `default`. Bila log gagal ditulis, perubahan data ikut dibatalkan. |
| LOG-NFR-02 | Batas integritas | Request Payment, Approval Request Payment, dan Approval Expense Report juga menulis ke database Sendigs lewat koneksi lain. Transaksi koneksi `default` tidak mencakup tulisan itu. Log mencatat hasil di aplikasi ini, bukan jaminan bahwa kedua database sama. |
| LOG-NFR-03 | Keamanan | `password`, `ga_secret`, dan field yang mengandung `token` atau `secret` diganti "[disembunyikan]" sebelum disimpan. Semua isi di-escape saat tampil. |
| LOG-NFR-04 | Kinerja | Daftar, filter, dan paginasi diproses di server. Isi `data` hanya diambil untuk catatan pada halaman yang tampil, paling banyak 100, karena kolom Perubahan membutuhkannya. |
| LOG-NFR-05 | Alamat | ID mengandung garis miring, jadi riwayat memakai query string (`?ref_table=...&ref_id=...`), bukan segmen URL. |
| LOG-NFR-06 | Masa simpan | Tidak ada penghapusan otomatis (Q-02). Aturan 60 hari di Labmania adalah jawaban klien Labmania dan tidak berlaku otomatis di sini. |

## 8. Tahapan yang diusulkan

| Tahap | Cakupan | Alasan urutan |
|---|---|---|
| 1 | Tabel, helper, izin, halaman Activity Log, dan Master Biaya sebagai percontohan. Cabang update Master Biaya, Subcont Perusahaan, dan Tenaga Ahli diperbaiki agar tidak menimpa pembuat. | Master Biaya hanya punya 3 titik tulis, jadi seluruh alur bisa diuji dari ujung ke ujung dengan risiko kecil. |
| 2 | Kasbon Project, Approval Kasbon, Overbudget, Expense Report dan approval-nya, Request Payment dan approval-nya | Menyangkut uang keluar. |
| 3 | Penawaran, SPK dan approval-nya, Project Budgeting dan approval-nya | Menyangkut nilai kontrak dan komisi. |
| 4 | Users, Permissions, Menus, Employees, Divisions, master lainnya, Laporan Kunjungan, Plan Tagih, Penerimaan | Melengkapi cakupan. |

Modul lain di `application/modules/` di luar daftar ini tidak termasuk, termasuk folder cadangan seperti `kasbon_project_backup`.

## 9. Keputusan

Semua dijawab user pada 23-12-2026 dengan menyetujui usulan.

| ID | Pertanyaan | Keputusan |
|---|---|---|
| Q-01 | Siapa yang boleh membuka Activity Log? | Group 1 dan manajemen. Database belum punya group manajemen, jadi izin `Activity_Log.View` diberikan per pengguna atau lewat group baru. |
| Q-02 | Berapa lama catatan disimpan? | Simpan tanpa batas dulu, lalu putuskan setelah ukuran nyatanya terlihat |
| Q-03 | Apakah urutan tahap di bagian 8 sudah sesuai? | Uang keluar lebih dulu |
| Q-04 | Apakah login dan logout perlu dicatat? | Tidak, sama dengan Labmania |

## 10. Riwayat perubahan

| Versi | Tanggal | Perubahan |
|---|---|---|
| draf 1 | 23-12-2026 | Penyusunan awal dari REQ-01, analisis kode project ini, dan referensi Labmania |
| 1.0 | 23-12-2026 | Q-01 sampai Q-04 disetujui. LOG-NFR-04 disesuaikan dengan kolom Perubahan pada mockup. ERD ditambahkan. |
