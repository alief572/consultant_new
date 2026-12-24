# Konsep Activity Log Tahap 4B: Akses dan Laporan Kunjungan

- **Versi:** draf 1, 24-12-2026
- **Status:** disetujui user 24-12-2026 (P-01 sampai P-04 sesuai usulan). T-01, T-02, dan T-03 sudah diperbaiki; 4B-1 sampai 4B-3 sudah dibangun.
- **Sumber permintaan:** `docs/requests.md` REQ-01, REQ-04
- **Konsep induk:** `docs/fr-nfr-activity-log.md`. Kebutuhan LOG-FR dan LOG-NFR di sana tetap berlaku; dokumen ini hanya menambah yang khusus tahap 4B.
- **Mockup:** `ui-mockup/activity-log-tahap-4b.html`
- **ERD:** tidak berubah. Tahap 4B memakai tabel `activity_logs` dari tahap 1.

| Penanda | Arti |
|---|---|
| `[REQ]` | Diminta atau disetujui user |
| `[KODE]` | Terbaca di kode atau database lokal pada 24-12-2026, belum dijalankan |
| `[USULAN]` | Usulan analis, belum dinyatakan user |

---

## 1. Ringkasan

Tahap terakhir. Yang dicatat: siapa membuat atau mengubah akun, hak akses, dan menu, serta perubahan laporan kunjungan. Perubahan hak akses menentukan siapa bisa menyetujui dan membayar, jadi perlu jejak per izin.

## 2. Cakupan pencatatan

| Modul di log | Kejadian | Aksi | Fungsi `[KODE]` | Tabel |
|---|---|---|---|---|
| Users | Tambah, ubah, hapus akun | Tambah, Ubah, Hapus | `Setting::save_user`, hapus di `Setting::index` (bisa banyak sekaligus, satu catatan per akun) | `users` |
| Users | Ubah hak akses | Ubah | `Setting::save_permission` | `user_permissions` |
| Users | Aktifkan dan reset 2FA | Ubah | `Users::setup_2fa`, `Users::reset_2fa` | `users` |
| Permissions | Tambah, ubah, hapus izin | Tambah, Ubah, Hapus | `save_data_permissions`, `hapus_Permissions` | `permissions` |
| Menus | Tambah menu beserta empat izinnya, ubah, hapus menu beserta izinnya | Tambah, Ubah, Hapus | `save_data_Menus`, `hapus_Menus` | `menus`, `permissions` |
| Laporan Kunjungan | Simpan draf atau final, ubah, hapus | Tambah, Ubah, Hapus | `save`, `update`, `delete` | `visit_report_*` |
| Laporan Kunjungan | Status action plan, status dan hasil improvement | Ubah | `update_action_plan_status`, `toggle_action_plan_status`, `toggle_improvement_status`, `update_improvement_hasil` | `visit_report_*` |

**Tidak dicatat:** login dan logout (Q-04), membuka, mencari, mencetak, membuat PDF, dan mengirim email laporan (P-02).

Semua tabel di atas InnoDB di lokal `[KODE]`, jadi cara "log dulu" tahap 4A tidak diperlukan.

## 3. Kebutuhan fungsional tambahan

| ID | Kebutuhan | Sumber |
|---|---|---|
| LOG4B-FR-01 | Password dan kunci 2FA tidak pernah disimpan, baik teks asli maupun hasil acak. Yang dicatat hanya "Password: diganti" dan "2FA: diaktifkan" atau "direset". | LOG-NFR, plan issue 2 |
| LOG4B-FR-02 | Hak akses ditulis per izin yang bertambah atau berkurang, dengan nama izin (mis. `Penawaran.Add`), bukan ID. | LOG-FR-04 |
| LOG4B-FR-03 | Data akun (nama, username, email, HP, alamat, kota) ditampilkan apa adanya. Departemen dan karyawan ditampilkan sebagai nama. | `[USULAN]`, P-01 |
| LOG4B-FR-04 | Laporan kunjungan mencatat kegiatan, action plan, dan improvement per baris. Simpan sebagai final tercatat sebagai perubahan Status. | LOG-FR-04, `[USULAN]` |
| LOG4B-FR-05 | Hapus menyimpan isi lengkap, termasuk izin yang ikut terhapus bersama menu. | LOG-FR-04 |
| LOG4B-FR-06 | Tombol Riwayat ada di daftar Users, Permissions, Menus, dan laporan per SPK, hanya untuk pemilik izin `Activity_Log.View`. | LOG-FR-08, LOG-FR-09 |

## 4. Kebutuhan non-fungsional tambahan

| ID | Kategori | Kebutuhan |
|---|---|---|
| LOG4B-NFR-01 | Integritas | Log gagal, data ikut batal. Users, Permissions, dan Menus belum memakai transaksi, jadi ditambahkan `[KODE]`. |
| LOG4B-NFR-02 | Keamanan | Diuji khusus: isi `activity_logs` tidak memuat password, hash, atau `ga_secret`. |
| LOG4B-NFR-03 | Perilaku lama | Cara simpan, izin, dan alur layar tidak berubah. |

## 5. Temuan di kode

Terbaca dari kode, **belum dijalankan**, dan di luar pekerjaan log. Tidak diperbaiki tanpa persetujuan.

| ID | Temuan `[KODE]` | Dampak | Usulan |
|---|---|---|---|
| T-01 | Edit akun tanpa mengisi password: form mengirim field kosong, `save_user` tetap memakai `isset($_POST['password'])` dan menyimpan hash dari teks kosong. | Password akun terganti setiap diedit; pemiliknya tidak bisa login. | Perbaiki dulu, sebelum 4B-1 (P-03) |
| T-02 | `save_data_Menus` menyisipkan empat izin **sebelum** memeriksa hak akses. | Pengguna tanpa hak bisa menambah baris izin. | Perbaiki bersama 4B-2 |
| T-03 | `hapus_Menus` menghapus izin berdasarkan **judul** menu (`nm_menu`). Di lokal ada 10 judul kembar. | Menghapus satu menu bisa menghapus izin menu lain yang judulnya sama. | Perbaiki bersama 4B-2 |
| T-04 | Hapus izin tidak membersihkan `user_permissions`. Di lokal ada 404 baris yang menunjuk izin yang sudah tidak ada. | Data sisa. | Dilaporkan |
| T-05 | Fungsi status action plan dan improvement tidak memeriksa hak akses. | Siapa pun yang sudah login bisa mengubah lewat alamatnya. | Dilaporkan |
| T-06 | `reset_2fa` bisa dibuka langsung tanpa memeriksa password. | 2FA bisa direset dari sesi yang sedang terbuka. | Dilaporkan |

## 6. Risiko

| Risiko | Penanganan |
|---|---|
| Kesalahan di 4B bisa mengunci pengguna dari aplikasi | Diuji di database sementara; uji browser hanya pada akun dan menu uji |
| Menu uji ikut menambah izin | Dibersihkan setelah uji |
| Struktur server berbeda | Cek engine dan kolom sebelum deploy |

## 7. Pembagian pengerjaan `[USULAN]`

| Bagian | Isi |
|---|---|
| 4B-1 | Users: akun, hak akses, 2FA |
| 4B-2 | Permissions dan Menus |
| 4B-3 | Laporan Kunjungan |

**Kriteria terima tiap bagian:** semua kejadian di bagian 2 tercatat benar; log yang sengaja digagalkan tidak meninggalkan perubahan; tes di database sementara; uji browser; data uji dibersihkan.

## 8. Pertanyaan untuk user

| ID | Pertanyaan | Usulan |
|---|---|---|
| P-01 | Data akun (email, HP, alamat) tampil apa adanya? | Ya, sama seperti data customer (4A P-02) |
| P-02 | Kirim email laporan kunjungan ikut dicatat? | Tidak; tidak mengubah data |
| P-03 | Perbaiki T-01 (password terganti saat edit) sebelum 4B-1? | Ya |
| P-04 | Dikerjakan per bagian (4B-1 sampai 4B-3)? | Per bagian |

## 9. Riwayat perubahan

| Versi | Tanggal | Perubahan |
|---|---|---|
| draf 1 | 24-12-2026 | Analisis empat modul, cakupan, temuan, dan mockup |
