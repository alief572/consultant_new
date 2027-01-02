# Konsep Wajib Ganti Password dan Masa Berlaku 3 Bulan

- **Versi:** draf 3, 02-01-2027
- **Status:** disetujui user 02-01-2027. Migrasi lokal dan kode sudah dikerjakan, menunggu pengecekan user. Server belum disentuh.
- **Sumber permintaan:** `docs/requests.md` REQ-07
- **Mockup:** `ui-mockup/password-expiry.html`
- **Plan teknis:** `pm/issues/8-password-expiry/plan.md`
- **ERD:** berubah, satu kolom baru di `users`, sudah ada di `docs/diagrams/erd.drawio`.

| Penanda | Arti |
|---|---|
| `[REQ]` | Diminta atau dipilih user |
| `[KODE]` | Terbaca di kode atau database lokal pada 02-01-2027 |
| `[USULAN]` | Usulan analis, perlu persetujuan |

---

## 1. Ringkasan

Saat fitur aktif, semua user wajib mengganti password sebelum bisa memakai aplikasi. Password baru harus memenuhi aturan di bagian 2 dan berlaku 3 bulan. Setelah lewat 3 bulan, user wajib menggantinya lagi.

Kondisi sekarang `[KODE]`:

- Form Users hanya mewajibkan password diisi. Tidak ada aturan panjang atau isi.
- User tidak bisa mengganti password sendiri. Hanya admin yang bisa, lewat menu Users.
- Tabel `users` tidak menyimpan tanggal password terakhir diganti.
- Database lokal berisi 108 akun, 105 di antaranya aktif, dan 9 akun memakai 2FA.

## 2. Aturan password

| ID | Aturan | Sumber |
|---|---|---|
| PWD-BR-01 | Minimal 8 karakter. | `[REQ]` |
| PWD-BR-02 | Ada huruf besar dan huruf kecil. | `[REQ]` |
| PWD-BR-03 | Ada angka. | `[REQ]` |
| PWD-BR-04 | Ada simbol, yaitu karakter selain huruf, angka, dan spasi. Contoh: `! @ # $ % _ -`. | `[REQ]`, batasan simbol `[USULAN]` |
| PWD-BR-05 | Password baru berbeda dari password yang sedang dipakai. | `[REQ]` |
| PWD-BR-06 | Maksimal 72 byte, karena bcrypt mengabaikan sisanya. | `[USULAN]` |
| PWD-BR-07 | Password berlaku 3 bulan sejak tanggal diganti. | `[REQ]` |
| PWD-BR-08 | Masa berlaku dihitung per tanggal, bukan per jam, supaya user tidak terpotong di tengah hari. | `[USULAN]` |

Contoh PWD-BR-08: password yang diganti 2 Januari berlaku sampai akhir 2 April. User wajib menggantinya mulai 3 April. Jika tanggal akhirnya tidak ada di kalender, batasnya bergeser ke awal bulan berikutnya. Misalnya, 30 November menjadi 2 Maret di tahun biasa.

## 3. Kebutuhan fungsional

| ID | Kebutuhan | Sumber |
|---|---|---|
| PWD-FR-01 | Semua user lama wajib mengganti password satu kali saat fitur aktif. | `[REQ]` |
| PWD-FR-02 | User wajib mengganti password lagi setiap masa berlakunya lewat. | `[REQ]` |
| PWD-FR-03 | Selama wajib ganti, semua halaman aplikasi yang memakai pemeriksaan login bersama mengarahkan user ke halaman ganti password, termasuk untuk session yang sedang aktif. | `[USULAN]` |
| PWD-FR-04 | User dengan 2FA aktif harus lolos OTP sebelum bisa membuka halaman ganti password. | `[USULAN]` |
| PWD-FR-05 | User mengisi password lama, password baru, dan ulangi password baru. | `[USULAN]` |
| PWD-FR-06 | Halaman menjelaskan alasan wajib ganti. Saat user mengetik, tiap aturan diberi centang hijau jika terpenuhi dan silang merah jika belum. | `[USULAN]`, tanda `[REQ]` |
| PWD-FR-07 | Jika isian salah, password tidak berubah dan pesan menyebut apa yang harus diperbaiki. | `[USULAN]` |
| PWD-FR-08 | Jika berhasil, user masuk ke dashboard dan masa berlaku 3 bulan dimulai. | `[REQ]` |
| PWD-FR-09 | User bisa Sign out dari halaman ganti password. | `[USULAN]` |
| PWD-FR-10 | Password yang dibuat atau diganti admin lewat menu Users mengikuti aturan yang sama dan langsung berlaku 3 bulan. User tidak diminta menggantinya lagi saat login pertama. | `[REQ]` |
| PWD-FR-11 | Jika admin mengubah data user tanpa mengisi password, masa berlaku tidak berubah. | `[USULAN]` |
| PWD-FR-12 | Penggantian password tercatat di Activity Log tanpa isi password. | `[USULAN]` |

**Tidak termasuk:** riwayat beberapa password terakhir, peringatan sebelum masa berlaku habis, email pengingat, fitur lupa password, dan pengaturan masa berlaku lewat menu.

## 4. Alur

1. User login dengan username dan password.
2. Jika 2FA aktif, user memasukkan OTP.
3. Aplikasi memeriksa tanggal ganti password.
   - Masih berlaku: user masuk seperti biasa.
   - Kosong atau sudah lewat: user diarahkan ke halaman ganti password.
4. User mengisi form.
   - Isian salah: pesan tampil, user tetap di halaman ini.
   - Isian benar: password dan tanggal ganti tersimpan, user masuk ke dashboard.
   - Sign out: session berakhir. Saat login lagi, user kembali ke langkah 3.

## 5. Kebutuhan non-fungsional

| ID | Kategori | Kebutuhan |
|---|---|---|
| PWD-NFR-01 | Keamanan | Aturan diperiksa di server. Tanda di halaman hanya membantu user. |
| PWD-NFR-02 | Keamanan | Password disimpan sebagai hash. Isi dan hash password tidak masuk log atau pesan. |
| PWD-NFR-03 | Keandalan | Password, tanggal ganti, dan catatan log tersimpan bersama. Jika salah satu gagal, semuanya dibatalkan. |
| PWD-NFR-04 | Aksesibilitas | Form bisa dipakai dengan keyboard, setiap isian punya label, dan status aturan tidak hanya dibedakan dengan warna. |
| PWD-NFR-05 | Tampilan | Halaman bisa dipakai di desktop dan HP. |

## 6. Perubahan data

| Tabel | Kolom | Tipe | Arti |
|---|---|---|---|
| `users` | `password_changed_at` | `DATETIME NULL` | Waktu password terakhir diganti. Kosong berarti wajib ganti. |

Semua user lama bernilai kosong setelah migrasi, sehingga PWD-FR-01 terpenuhi tanpa mengubah password mereka. Migrasi dijalankan di database lokal dulu `[REQ]`.

## 7. File yang akan diubah

Semua path di bawah `application/`, kecuali test.

| File | Perubahan |
|---|---|
| `modules/users/sql/password_expiry.sql` (baru) | Menambah kolom, dengan cara rollback |
| `libraries/MY_Form_validation.php` | Rule aturan password untuk form user dan admin |
| `modules/users/models/Users_model.php` | Cek masa berlaku dan simpan password beserta log |
| `core/Admin_Controller.php` | Mengarahkan user ke halaman ganti password |
| `modules/users/controllers/Users.php` | Halaman dan proses ganti password |
| `modules/users/views/ganti_password.php` (baru) | Form sesuai mockup |
| `modules/users/controllers/Setting.php` | Aturan dan tanggal ganti di form Users |
| `modules/users/views/users_form.php` | Keterangan aturan password |
| `modules/users/views/confirm_setup_2fa.php`, `confirm_reset_2fa.php` | Batas input password 32 menjadi 72, supaya password panjang tetap bisa dipakai |
| `tests/PasswordExpiryTest.php` (baru) | Test aturan, masa berlaku, dan alur ganti password |

## 8. Kriteria terima

1. User lama yang login diarahkan ke halaman ganti password dan tidak bisa membuka halaman lain dengan mengetik URL-nya.
2. Password 7 karakter, atau tanpa huruf besar, huruf kecil, angka, atau simbol, ditolak dengan pesan yang jelas.
3. Password lama yang salah, password baru yang sama, dan isian ulang yang berbeda ditolak.
4. Setelah berhasil, user masuk ke dashboard dan tidak diminta ganti lagi saat login berikutnya.
5. Password yang diganti 2 Januari masih berlaku pada 2 April dan wajib diganti pada 3 April.
6. User yang password-nya baru diganti admin bisa langsung masuk.
7. Mengubah data user tanpa mengisi password tidak mengubah masa berlakunya.
8. Activity Log mencatat penggantian tanpa menampilkan password.

## 9. Risiko

| ID | Risiko | Penanganan |
|---|---|---|
| R-01 | Jika kode naik ke server sebelum migrasi, semua user terkunci di halaman ganti password karena penyimpanan gagal. | Jalankan migrasi dulu, baru kode. |
| R-02 | Session yang sedang aktif langsung diarahkan saat fitur naik, sehingga form yang belum disimpan bisa hilang. | Naikkan fitur di luar jam kerja. |
| R-03 | User yang lupa password lama tidak bisa mengganti sendiri. | Admin menggantinya lewat menu Users. |
| R-04 | Session di perangkat lain tetap aktif setelah password diganti. | Diterima untuk tahap ini. |
| R-05 | User bisa bergantian memakai dua password. | Diterima sesuai pilihan user di PWD-BR-05. |
| R-06 | User tanpa 2FA tidak melihat pesan "Password berhasil diganti" di dashboard, karena pemberitahuan 2FA di `Admin_Controller` menimpanya. | Password tetap tersimpan. Perilaku lama, tidak diubah di sini. |

## 10. Temuan di luar cakupan

| ID | Temuan `[KODE]` | Dampak | Usulan |
|---|---|---|---|
| T-01 | `Jurnal_nomor` dan `Jurnal_fn` di modul `jurnal_nomor` tidak memakai `Admin_Controller`, dan constructor `Jurnal_nomor` tidak memeriksa login. | Halamannya tidak ikut mengarahkan user ke ganti password, dan mungkin bisa dibuka tanpa login. | Diperiksa terpisah |

## 11. Riwayat perubahan

| Versi | Tanggal | Perubahan |
|---|---|---|
| draf 1 | 02-01-2027 | Analisis, aturan, alur, perubahan data, daftar file, dan mockup |
| draf 2 | 02-01-2027 | Disetujui user; ERD diperbarui dan migrasi lokal dijalankan |
| draf 3 | 02-01-2027 | Kode dan test selesai; R-06 ditambahkan |
