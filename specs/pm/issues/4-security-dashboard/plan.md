# Plan: perbaikan temuan security audit Dashboard

## Context
Audit modul dashboard menemukan lima celah. Plan ini mengerjakan poin **1, 2, 4, dan 5**. Poin 3 (kunci 2FA dikirim ke `api.qrserver.com`) **tidak dikerjakan** atas permintaan user.

Hasil yang dituju: 2FA tidak bisa dimatikan tanpa OTP, halaman pembelian/produksi hanya untuk pemegang izin, data PO/invoice tampil aman, dan akun nonaktif langsung kehilangan akses.

Keputusan user:
- User yang kehilangan HP dibantu lewat **tombol Reset 2FA untuk admin**.
- **Kode Sales Order mati di dashboard ikut dihapus.** Pemblokiran `.env`/`.git` tidak ikut.

## Urutan pengerjaan

### 1. Tutup bypass 2FA (poin 1, tinggi)
`application/modules/users/controllers/Users.php`
- `reset_2fa()` dan `setup_2fa()` menjadi `private`, sehingga URL-nya menghasilkan 404. Keduanya hanya dipanggil dari halaman konfirmasi.
- `confirm_reset_2fa()`: POST wajib berisi password **dan OTP valid** milik user di session (bukan `username` dari POST). Gagal: flash error lalu redirect. Berhasil: panggil `reset_2fa()`. Alur lama merender view `users/reset_2fa` yang tidak ada dan tidak berhenti saat password salah.
- `confirm_setup_2fa()`: cek password user di session, lalu panggil `setup_2fa()`, yang selalu menolak bila 2FA sudah aktif (pengecualian untuk POST dihapus).
- Semua method 2FA mengarahkan ke `login` bila belum login.
- Redirect ke `users/setup_2fa` diganti `users/confirm_setup_2fa`. Redirect ke `users/profile` (halaman tidak ada) diganti `dashboard`.

`application/modules/users/views/confirm_reset_2fa.php`: tambah input OTP.

Token CSRF terpisah tidak diperlukan, karena kedua aksi kini butuh password yang tidak diketahui penyerang.

**Reset oleh admin**
- Pindahkan `_simpan_2fa()` ke `Users_model` sebagai `simpan_2fa()` supaya dipakai bersama. Pencatatan Activity Log dan rollback-nya tetap.
- `Setting.php`: method baru `reset_2fa($id)`, hanya POST, `restrict($this->managePermission)`, tolak ID tidak valid atau akun terhapus, lalu kembali ke form edit dengan pesan.
- `views/users_form.php`: form kecil terpisah di luar form utama, dengan konfirmasi, tampil hanya saat edit dan 2FA user aktif.
- Izin `Users.Manage` tidak ada di database lokal, jadi praktiknya hanya grup admin yang bisa memakainya.

### 2. Akun nonaktif langsung kehilangan akses (poin 5)
`application/modules/users/libraries/Auth.php`, `is_login()`: selain session, pastikan user masih ada, `deleted` kosong/0, dan `st_aktif` tidak 0 (aturan sama dengan `login()`). Hasil disimpan di properti agar hanya satu query per request.

Perbaikan di sini berlaku untuk semua pemanggil: `Admin_Controller`, `Users`, dan `restrict()`. User nonaktif diarahkan ke form login tanpa redirect berulang, karena `Users::login()` memakai fungsi yang sama.

### 3. Hak akses dashboard (poin 2)
Baris pertama tiap method memanggil `$this->auth->restrict()`. Semua izin sudah ada di tabel `permissions`:

| Method | Izin |
|---|---|
| `purchase`, `list_approval_pr`, `list_po_release` | `Dashboard_Purchase.View` |
| `monitoring_po`, `search_monitoring_po`, `detail_incoming`, `view_invoice_po` | `Monitoring_PO.View` |
| `monitoring_produksi` | `Monitoring_Produksi.View` |
| `Dashboard_ppic::index` | `Monitoring_PPIC.View` |

`Dashboard::index()` **tetap terbuka** untuk semua user login. Itu halaman awal dan tujuan redirect saat akses ditolak, jadi membatasinya bisa menyebabkan redirect berulang.

### 4. Hapus kode Sales Order mati
- `Dashboard.php`: hapus `get_add`, `get_add2`, `get_result`, dan semua query SO di `index()`. Sisakan enam angka approval.
- `views/index.php`: hapus blok tabel SO dalam komentar HTML beserta JS-nya. PHP di dalam komentar HTML tetap dijalankan, sehingga nama customer ikut terkirim di source halaman bila ada data SO.
- `get_sales_order()` di `app_helper.php` **tidak dihapus**, karena dipakai modul lain.

### 5. Escape output (poin 4)
Bungkus nilai teks dari database dengan `html_escape()` (bawaan CodeIgniter). Contoh: `value="<?= html_escape($data_invoice['notes']) ?>"`. Untuk `strtoupper`/`ucfirst`, escape dilakukan paling luar.
- HTML di `Dashboard::search_monitoring_po()`, termasuk atribut `data-*`.
- View dashboard: `view`, `view_pro`, `view_ret`, `view_inc`, `view_detail_incoming_material`, `view_detail_incoming_stok`, `monitoring_po`, `list_approval_po`, `list_po_release`, `dashboard_monitoring_produksi`, dan `dashboard_ppic/views/index.php`.
- Angka, tanggal terformat, dan badge HTML buatan kode tidak di-escape.

Berbeda dari Master Biaya (menolak karakter di input), di sini escape dilakukan saat tampil: data ditulis banyak modul, data lama harus ikut aman, dan nama supplier sah memuat `&` atau `'`.

### 6. Dokumen dan test
- Salin plan ini ke `specs/pm/issues/4-security-dashboard/plan.md`.
- `tests/DashboardSecurityTest.php` baru, meniru fixture `tests/MasterBiayaSecurityTest.php`.
- `tests/ActivityLog4B1Test.php`: sesuaikan untuk `simpan_2fa()` di model dan redirect baru.

## Verifikasi
Tanpa tes lewat web, sesuai preferensi user.
1. `php -l` untuk semua file PHP yang berubah.
2. `DashboardSecurityTest.php` memastikan:
   - reset ditolak bila password atau OTP salah, dan `ga_secret` tidak berubah; berhasil bila keduanya benar;
   - `reset_2fa` dan `setup_2fa` di `Users` tidak publik, dan setup ditolak bila 2FA sudah aktif;
   - reset admin ditolak tanpa izin atau lewat GET, dan tercatat di log bila berhasil;
   - `is_login()` bernilai false untuk akun nonaktif, terhapus, atau tidak ada;
   - setiap method pada tabel langkah 3 ditolak tanpa izin;
   - `<script>` dan `"` pada catatan, supplier, dan material tampil sebagai teks.
3. Jalankan semua test PHP dan JS di `tests/`, dibandingkan dengan hasil sebelum perubahan. Test memakai database sementara di MySQL lokal; pastikan config masih `localhost` sebelum menjalankan.
4. Grep: tidak ada sisa pemanggil `get_add`, `get_result`, `users/setup_2fa`, atau `users/profile`.

## Risiko dan yang tidak tercakup
- **Akses berkurang:** user yang selama ini membuka halaman pembelian lewat URL tanpa izin akan ditolak. Cek pemegang izin di server sebelum rilis; angka di database lokal bisa berbeda.
- **Poin 3 tetap terbuka:** kunci 2FA masih terkirim ke pihak ketiga saat aktivasi.
- **Percobaan OTP belum dibatasi**, jadi tebakan berulang masih mungkin bagi penyerang yang sudah punya password.
- **Modul Receive Invoice** (`purchase_order_payment`): `save_invoice()` belum mengecek izin dan tampilannya sendiri belum di-escape.
- `.env`/`.git` di folder web dan CSRF global belum ditangani.
- Perubahan lokal yang belum di-commit (`constants.php`, `database.php`, `.env`, `laravel/`, `load_env.php`) tidak disentuh. Commit hanya dibuat bila diminta.

## Tambahan saat implementasi
- `views/view_inc.php`: `no_po` milik invoice (diisi mentah dari POST di `purchase_order_payment/save_invoice`) digabung langsung ke SQL. Ini SQL injection tersimpan yang terlewat saat audit; ditutup dengan `$this->db->escape()`.
- `Dashboard::list_po_release()`: `print()` debug nomor PR ikut di-escape.
- `views/view_inc.php`: blok `print_r` lalu `exit` dihapus, karena menghentikan halaman bila incoming tidak punya detail.
