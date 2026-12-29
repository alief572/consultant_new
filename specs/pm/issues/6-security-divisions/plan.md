# Plan: perbaikan temuan security audit Divisions

Status: **selesai dikerjakan 29-12-2026**. Belum dilihat di browser.

## Context
Audit modul `divisions` menemukan:
- `get_data_divisions()` tidak mengecek izin, sehingga semua user login bisa membaca daftar divisi dan perusahaan.
- `add` dan `edit` lewat POST tidak mengecek izin. Keduanya gagal di lokal hanya karena tabel `divisions` tidak ada di database aplikasi. Bila tabelnya ada di server, user tanpa izin bisa menulis, dan `edit` tanpa `id` mengubah semua baris.
- Nama perusahaan dan divisi tampil tanpa escape.
- ID kosong menampilkan divisi pertama, dan pencarian tabel tidak menemukan data yang ada.

Hasil yang dituju: modul menjadi murni baca, hanya untuk pemegang `Master_Department.View`, dan pencariannya berfungsi. Kelima saran audit dikerjakan. Polanya sama dengan modul Employees yang baru selesai.

## Urutan pengerjaan

### 1. Izin
`application/modules/divisions/controllers/Divisions.php`
- Panggil `$this->auth->restrict($this->viewPermission)` di constructor sebelum model dimuat, lalu hapus panggilan per method di `index()` dan `view()`.
- Hapus properti izin Add, Manage, dan Delete. Data di tabel `permissions` tidak disentuh.

### 2. Hapus kode mati
- `Divisions.php`: hapus `add`, `edit`, dan `delete`. Tersisa `index`, `view`, dan `get_data_divisions`.
- Hapus `views/add.php` dan `views/edit.php`.
- `views/index.php`: hapus `deleteData()`.

Tidak ada modul lain yang memanggil method, view, atau model ini. Layar yang aktif hanya punya tombol lihat, sesuai catatan T-01 di `specs/docs/fr-nfr-activity-log-tahap-4a.md`. Method tak terpakai di `Master_model.php` dibiarkan, karena tidak bisa dibuka lewat URL.

### 3. 404 pada detail
`Divisions::view($id)`: ambil divisi lebih dulu. Bila ID kosong atau tidak ditemukan, panggil `show_404()`. ID kosong harus ditolak sebelum memanggil `getData()`, karena fungsi itu mengembalikan semua baris bila nilainya kosong.

### 4. Escape
- `views/index.php`: kolom ID, nama, dan perusahaan memakai `$.fn.dataTable.render.text()` lewat `columnDefs`, sama seperti `employees/views/index.php`. Kolom tombol tetap HTML.
- `Divisions_model.php`: ID di link tombol dibungkus `rawurlencode()`.
- `Divisions::view()`: daftar perusahaan dibungkus `html_escape()`, karena `form_dropdown()` tidak meng-escape teks pilihan.
- `views/view.php`: dropdown perusahaan di-`disabled`, karena `readonly` tidak berpengaruh pada dropdown. Penguncian dibatasi ke `#form_proses_bro`.

### 5. Pencarian
`application/modules/divisions/models/Divisions_model.php`: syarat kedua dan ketiga memakai `or_like`, di query data dan query jumlah. Kata kunci cukup cocok dengan salah satu dari ID, nama, atau perusahaan.

### 6. Dokumen dan test
- Salin plan ini ke `specs/pm/issues/6-security-divisions/plan.md`.
- `tests/DivisionsSecurityTest.php` baru, meniru `tests/EmployeesSecurityTest.php`: database sementara di MySQL lokal, dihapus setelah selesai, dan berhenti bila config bukan `localhost`. Folder `tests/` diabaikan git, jadi perlu `git add -f` saat commit.

Tidak ada perubahan struktur database, data, menu, atau modul lain.

## Verifikasi
Tanpa tes lewat web, sesuai preferensi user.
1. `php -l` untuk semua file PHP yang berubah.
2. `DivisionsSecurityTest.php` memastikan:
   - tanpa izin, modul ditolak sebelum model dimuat;
   - method publik hanya `index`, `view`, dan `get_data_divisions`;
   - detail tampil untuk ID yang benar, dan 404 untuk ID kosong, `0`, atau tidak ada;
   - pencarian menemukan data lewat ID, nama, dan perusahaan, serta kosong untuk kata yang tidak cocok;
   - `<script>` pada nama divisi dan perusahaan tampil sebagai teks di detail, dan kolom daftar memakai render teks (diperiksa dari source).
3. Test yang sama dijalankan pada salinan kode lama dan harus gagal pada celah di atas.
4. Semua test di `tests/` dibandingkan dengan hasil sebelum perubahan. Saat ini 12 test sudah gagal: 2 Expense Project, dan 10 Cashflow karena PHPUnit tidak terpasang.
5. Grep: tidak ada sisa pemanggil method atau view yang dihapus.

## Risiko dan yang tidak tercakup
- **Server perlu dicek.** Jalankan `SHOW TABLES LIKE 'divisions';` di database aplikasi. Bila tabelnya ada, celah tulis aktif sampai perbaikan ini dirilis, dan isi tabel itu perlu diperiksa.
- **Akses berkurang.** User tanpa `Master_Department.View` tidak lagi bisa mengambil daftar. Di lokal pemegangnya 29 dari 105 user aktif; angka di server bisa berbeda.
- **Tampilan perlu dilihat sekali di browser:** tabel daftar, pencarian, dan halaman detail.
- **Izin bernama `Master_Department`** dipakai bersama menu Master Department (menu 251), jadi pemegang izin itu juga bisa membuka Master Divisi. Pemisahan izin tidak termasuk.
- Perubahan modul Employees yang belum di-commit dan file lokal user (`constants.php`, `database.php`, `.env`, `laravel/`, `load_env.php`) tidak disentuh. Commit hanya dibuat bila diminta.
