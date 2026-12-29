# Plan: perbaikan temuan security audit Employees

Status: **selesai dikerjakan 29-12-2026**. Belum dilihat di browser.

## Context
Audit modul `employees` menemukan bahwa semua user yang login bisa membaca gaji, rekening, KTP, NPWP, dan data keluarga karyawan, termasuk karyawan perusahaan lain. Dari 105 user aktif, hanya 25 yang memegang izin `Master_Employee.View` (database lokal).

Yang dikerjakan, sesuai keputusan user:
1. Pengecekan izin.
2. Filter perusahaan pada halaman detail.
3. Penghapusan method mati.
4. Escape data di tabel daftar.

**Tidak dikerjakan:** penggantian enkripsi gaji (`Dekripsi()` di `json_helper.php`).

Hasil yang dituju: hanya pemegang izin yang bisa membuka modul, detail hanya bisa dibuka untuk karyawan yang muncul di daftar, dan modul menjadi murni baca.

## Kondisi sekarang
- `Employees.php` mendeklarasikan empat izin, tetapi tidak pernah memanggil `restrict()`.
- `get_data_employees()` menyaring `flag_active = 'Y'` dan `company_id = 'COM003'`. `view($id)` tidak menyaring apa pun, sehingga 18 karyawan tampil di daftar tetapi 259 lainnya bisa dibuka lewat ID.
- `employees/view` **tanpa ID** juga bermasalah: `getData()` mengambil semua karyawan bila nilainya kosong, lalu halaman menampilkan yang pertama.
- `add`, `addHisfamily`, `family`, `listfamily`, `addfamily`, `edit`, dan `delete` memanggil `Enkripsi()` atau `getAcccesmenu()` yang tidak ada, atau menulis ke tabel `family` yang tidak ada di database aplikasi. Tabel `employees` di database aplikasi adalah view ke tabel `users`, jadi kode ini berbahaya bila suatu saat "diperbaiki".
- Hal yang sama sudah tercatat di `specs/docs/fr-nfr-activity-log-tahap-4a.md` (T-01 sampai T-03). User menyetujui pada 24-12-2026 (P-03) bahwa Master Employee keluar dari cakupan log karena tidak punya aksi ubah data. Penghapusan ini sejalan dengan keputusan itu.
- Halaman detail hanya baca dan tidak punya tombol simpan, tetapi masih membawa sekitar 650 baris JavaScript dari form edit.

## Urutan pengerjaan

### 1. Izin
`application/modules/employees/controllers/Employees.php`
- Panggil `$this->auth->restrict($this->viewPermission)` di constructor, sebelum model dimuat. Pola ini sudah dipakai modul lain, misalnya `approval_penawaran`.
- Dipasang di constructor, bukan per method, karena semua method yang tersisa butuh izin yang sama. Method baru nantinya ikut terlindungi.
- Hapus properti izin Add, Manage, dan Delete yang tidak lagi terpakai. Data izinnya di tabel `permissions` tidak disentuh.

### 2. Filter perusahaan pada detail
`application/modules/employees/models/Employees_model.php`
- Pindahkan dua syarat daftar (aktif dan `COM003`) ke satu method `private`, lalu pakai di `get_data_employees()` dan method baru `get_detail_employee($id)`. Dengan satu sumber, daftar dan detail tidak bisa berbeda aturan lagi.
- `get_detail_employee()` selalu menyaring berdasarkan `id`, juga saat ID kosong.

`Employees::view($id)`
- Ambil karyawan lebih dulu. Bila tidak ada, panggil `show_404()` sebelum data keluarga, pendidikan, atau referensi dibaca. Pesannya sama untuk ID yang tidak ada dan ID di luar cakupan, sehingga keberadaan karyawan lain tidak terungkap.
- Hapus `getEmployees()` dari method ini, karena hasilnya (nama semua akun) tidak dipakai di halaman.

### 3. Hapus kode mati
`Employees.php`: hapus `add`, `addHisfamily`, `family`, `listfamily`, `addfamily`, `edit`, `delete`, `getDetail`, `getDept`, dan `getTitle`. Tiga yang terakhir hanya mengisi dropdown bertingkat di form tambah/edit, dan tidak berguna di halaman baca. Yang tersisa: `index`, `view`, `get_data_employees`.

View:
- Hapus file `add.php`, `edit.php`, dan `family.php`.
- `view.php`: hapus JavaScript form edit serta tombol "Add Family" dan "Add Education". Sisakan format NPWP dan penguncian isian. Dropdown ikut di-`disabled`; saat ini hanya `readonly`, yang tidak berpengaruh pada dropdown.
- `index.php`: hapus `deleteData()` dan empat variabel `$ENABLE_*` yang tidak dipakai.

Method lama di `Employees_model.php` yang tidak dipanggil **tidak ikut dihapus**. Method itu tidak bisa dibuka lewat URL, dan menghapus sekitar 2.000 baris akan menyulitkan pemeriksaan perubahan keamanan ini.

### 4. Escape
- `index.php`: kolom 1 sampai 10 memakai `$.fn.dataTable.render.text()`, pola yang sudah ada di `expense_report_project/views/pick_spk.php`. Kolom tombol tetap HTML.
- `get_data_employees()`: ID di dalam link tombol dibungkus `rawurlencode()`, karena kolom tombol memang tidak di-escape.
- `view()`: daftar pilihan dropdown dari database (perusahaan, divisi, kepala divisi, departemen, jabatan, posisi, status nikah, nama finger, hubungan keluarga, tingkat pendidikan) dibungkus `html_escape()` di controller.

Poin dropdown adalah **koreksi atas laporan audit**. Laporan menyebut isian halaman detail sudah aman; itu benar untuk `form_input()`, tetapi `form_dropdown()` bawaan CodeIgniter tidak meng-escape teks pilihannya. Data divisi dan perusahaan lokal tidak mengandung HTML.

### 5. Test
`tests/EmployeesSecurityTest.php` baru, meniru `tests/DashboardSecurityTest.php`: struktur tabel karyawan disalin tanpa isi ke database sementara, lalu dihapus. Tabel referensi `hr_sentral` di MySQL lokal hanya dibaca. Test berhenti bila config bukan `localhost`.

Folder `tests/` diabaikan git, jadi saat commit file ini perlu `git add -f`.

## Ringkasan file

| File | Perubahan |
|---|---|
| `controllers/Employees.php` | izin, 404, hapus 10 method |
| `models/Employees_model.php` | syarat bersama, method detail, ID di link |
| `views/index.php` | escape kolom, hapus JS hapus data |
| `views/view.php` | hapus JS dan tombol form edit, kunci dropdown |
| `views/add.php`, `edit.php`, `family.php` | dihapus |
| `tests/EmployeesSecurityTest.php` | baru |

Tidak ada perubahan struktur database, data, menu, atau modul lain.

## Verifikasi
Tanpa tes lewat web, sesuai preferensi user.

- [x] `php -l` untuk semua file PHP yang berubah.
- [x] Tanpa izin: membuat controller ditolak dengan `Master_Employee.View`, sebelum model dimuat.
- [x] Method publik controller hanya `index`, `view`, dan `get_data_employees`.
- [x] `view()` menampilkan karyawan aktif `COM003`, dan 404 untuk perusahaan lain, karyawan nonaktif, ID tidak ada, serta ID kosong.
- [x] Daftar tetap hanya berisi karyawan aktif `COM003`, termasuk saat pencarian dipakai.
- [x] `<script>` pada nama perusahaan, divisi, dan karyawan tampil sebagai teks di halaman detail.
- [x] Kolom daftar memakai render teks (diperiksa dari source, bukan di browser).
- [x] Test dijalankan juga terhadap kode lama dan harus gagal, untuk memastikan test benar-benar menangkap celahnya.
- [x] Semua test di `tests/` memberi hasil sama seperti sebelumnya. Sebelum pekerjaan ini 12 test sudah gagal: 2 Expense Project, dan 10 Cashflow karena PHPUnit tidak terpasang.
- [x] Grep: tidak ada sisa pemanggil method atau view yang dihapus.

## Risiko
- **Akses berkurang.** User tanpa izin yang selama ini membuka modul lewat URL akan ditolak. Periksa pemegang `Master_Employee.View` di server sebelum rilis; angka lokal bisa berbeda.
- **Karyawan nonaktif `COM003` (59 orang) tidak bisa dibuka lagi**, sama seperti di daftar. Bila HR membutuhkannya, daftar dan detail harus diubah bersama.
- **Tampilan perlu dilihat sekali di browser** setelah selesai, terutama halaman detail, karena JavaScript-nya banyak berkurang.
- **Bila rilis bermasalah**, cukup kembalikan commit; tidak ada data yang diubah.

## Tetap terbuka setelah pekerjaan ini
- Enkripsi gaji masih lemah.
- Semua pemegang `Master_Employee.View` tetap melihat gaji, rekening, dan KTP. Bila hanya sebagian yang berhak, perlu izin terpisah.
- Pembukaan halaman detail tidak dicatat di Activity Log, sesuai cakupan tahap 4A. Mencatatnya berarti mengubah keputusan itu.
- Modul `karyawan`, `master_karyawan`, dan `master_karyawan_backup` belum diaudit.
