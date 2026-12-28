# Plan: perbaikan temuan security audit Master Biaya

## Context
Audit `master_biaya` menemukan: (1) High, hak akses tidak dicek di server; (2) High, stored XSS lewat `nm_biaya` yang ditampilkan tanpa escape di banyak modul (dan disalin ke `nm_item`); (3) low, validasi input hanya di JavaScript; serta bug sorting kolom "Tipe Biaya".

Keputusan user:
- XSS ditutup dengan **menolak karakter berbahaya di input**, bukan escape di ratusan baris view.
- `master_tenaga_ahli` dan `master_subcont_perusahaan` **ikut diperbaiki** (pola sama, nama kolom sama).

## Perubahan
Controller di `application/modules/`:
`master_biaya/controllers/Master_biaya.php`, `master_tenaga_ahli/controllers/Master_tenaga_ahli.php`, `master_subcont_perusahaan/controllers/Master_subcont_perusahaan.php`.

### 1. Hak akses (ketiga controller)
Baris pertama tiap method memakai `$this->auth->restrict()` (sudah ada di `modules/users/libraries/Auth.php:196`) dengan properti permission yang sudah dideklarasikan:

| Method | Permission |
|---|---|
| `index`, `view`, `get_data_biaya` | `$this->viewPermission` |
| `add` | `$this->addPermission` |
| `edit` | `$this->managePermission` |
| `save_biaya` | `$post['id'] == ''` ? `addPermission` : `managePermission` |
| `del_biaya` | `$this->deletePermission` |

(`view` hanya ada di tenaga ahli dan subcont.)

### 2. Validasi di `save_biaya` (ketiga controller)
Sebelum transaksi dimulai, balas `{status:0, pesan:...}` bila:
- nama bukan string, kosong, atau cocok `/[<>"'\\\r\n]/` (pesan: nama tidak boleh mengandung `< > " ' \` atau baris baru);
- COA tidak ditemukan di `coa_master` (ketiga form memang mewajibkan COA);
- khusus `master_biaya`: `tipe_biaya` selain `1`/`2`.

Cek ditulis inline per controller, tanpa helper baru. View sudah menampilkan `res.pesan`, jadi tidak perlu diubah (diverifikasi saat implementasi untuk dua modul saudara).

### 3. Sorting "Tipe Biaya"
`master_biaya/models/Master_biaya_model.php:40`: kolom order `2` menjadi `'a.tipe_biaya'`.

### 4. Dokumen dan test
- Salin plan ini ke `specs/pm/issues/3-security-master-biaya/plan.md` (kebiasaan project: konsep di specs).
- Tambah `tests/MasterBiayaSecurityTest.php`, meniru fixture `tests/ActivityLogTest.php` (`FakeAuth::restrict` sudah tersedia): tanpa izin, `save_biaya`/`del_biaya` ditolak dan data tidak berubah; nama ber-`<script>` atau `'`, COA tidak ada, dan tipe salah ditolak; data valid tetap tersimpan. Berlaku untuk ketiga controller.

## Tindakan manual user (database, tidak saya jalankan)
**a. Sebelum deploy, cek permission.** Tanpa ini user non-admin bisa terblokir.
```sql
SELECT p.nm_permission, COUNT(gp.id_group) AS jml_group
FROM permissions p LEFT JOIN group_permissions gp ON gp.id_permission = p.id_permission
WHERE p.nm_permission LIKE 'Master\_Biaya.%' OR p.nm_permission LIKE 'Master\_Tenaga\_Ahli.%'
   OR p.nm_permission LIKE 'Master\_Subcont\_Perusahaan.%'
GROUP BY p.nm_permission;
```

**b. Cek data lama** (termasuk yang sudah dihapus, karena tetap tampil lewat join):
```sql
SELECT 'biaya' AS sumber, id, nm_biaya FROM kons_master_biaya WHERE nm_biaya REGEXP '[<>"\'\\\\]'
UNION ALL SELECT 'tenaga_ahli', id, nm_biaya FROM kons_master_tenaga_ahli WHERE nm_biaya REGEXP '[<>"\'\\\\]'
UNION ALL SELECT 'subcont', id, nm_biaya FROM kons_master_subcont_perusahaan WHERE nm_biaya REGEXP '[<>"\'\\\\]';
```
Baris yang muncul perlu diganti namanya. Salinan lama di kolom `nm_item` (tabel `kons_tr_penawaran_*`, `kons_tr_spk_budgeting_*`, `kons_tr_kasbon_*`) tidak ikut berubah, jadi cek tabel tersebut dengan pola yang sama bila ada temuan.

## Verifikasi
- `C:\xampp\php\php.exe -l` pada file yang diubah.
- Jalankan test baru dan `tests/ActivityLogTest.php` (butuh MySQL XAMPP aktif, memakai database uji).
- Tidak diuji lewat web, sesuai instruksi project.

## Di luar cakupan
- CSRF: nonaktif se-aplikasi, perlu penyesuaian semua AJAX, dikerjakan terpisah.
- `nm_item` yang diketik user di modul transaksi: sumber XSS lain yang belum diaudit, dan validasi di plan ini tidak menutupnya.
- `cookie_httponly = FALSE`: hardening global, disarankan sebagai tugas lanjutan.
