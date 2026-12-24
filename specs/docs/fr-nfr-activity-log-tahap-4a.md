# Konsep Activity Log Tahap 4A: Master Data

- **Versi:** draf 1, 24-12-2026
- **Status:** disetujui user 24-12-2026 (P-01, P-03, P-04 sesuai usulan). 4A-1 sampai 4A-3 sudah dibangun.
- **Sumber permintaan:** `docs/requests.md` REQ-01, REQ-02, REQ-04
- **Konsep induk:** `docs/fr-nfr-activity-log.md`. Kebutuhan LOG-FR dan LOG-NFR di sana tetap berlaku; dokumen ini hanya menambah yang khusus tahap 4A.
- **Mockup:** `ui-mockup/activity-log-tahap-4a.html`
- **ERD:** tidak berubah. Tahap 4A memakai tabel `activity_logs` dari tahap 1.

| Penanda | Arti |
|---|---|
| `[REQ]` | Diminta atau disetujui user |
| `[KODE]` | Terbaca di kode, database lokal, atau layar lokal pada 24-12-2026 |
| `[USULAN]` | Usulan analis, belum dinyatakan user |

---

## 1. Ringkasan

Data master dipakai untuk menyusun penawaran dan budget. Perubahan harga atau nama di sini mempengaruhi dokumen berikutnya, jadi yang dicatat adalah siapa mengubah apa, dengan nilai sebelum dan sesudah.

Daftar awal tahap ini berisi 9 modul. Sesudah diperiksa, **7 modul perlu log** dan 2 modul (Master Employee, Master Divisi) tidak punya aksi ubah data (T-01).

## 2. Cakupan pencatatan

| Modul di log | Kejadian | Aksi | Fungsi `[KODE]` | Tabel |
|---|---|---|---|---|
| Master Lab | Tambah, ubah, hapus | Tambah, Ubah, Hapus | `save_lab`, `del_lab` (di `Master_lab_model.php`) | InnoDB |
| Master Tenaga Ahli | Tambah, ubah, hapus | Tambah, Ubah, Hapus | `save_biaya`, `del_biaya` | InnoDB |
| Subcont Perusahaan | Tambah, ubah, hapus | Tambah, Ubah, Hapus | `save_biaya`, `del_biaya` | InnoDB |
| Master Customer | Tambah, ubah, hapus, termasuk PIC, bidang usaha, referensi, alamat tagihan | Tambah, Ubah, Hapus | `add` (dipakai juga untuk ubah), `delete` | InnoDB |
| Master Produk | Tambah, ubah, hapus produk beserta aktifitasnya, check point | Tambah, Ubah, Hapus | `konsultasi_new`, `konsultasi_edit`, `delete_konsultasi`, `aktifitas_check_point` | **MyISAM** |
| Master Aktifitas | Tambah, ubah, hapus, check point | Tambah, Ubah, Hapus | `aktifitas_new`, `aktifitas_edit`, `delete_aktifitas`, `aktifitas_check_point` | **MyISAM** |
| Master Kategori | Tambah, ubah, hapus | Tambah, Ubah, Hapus | `kategori_new`, `kategori_edit`, `save_new_kategori`, `save_edit_kategori`, `delete_kategori` | **MyISAM** |

**Fungsi hapus yang tidak dipanggil layar mana pun** tetapi alamatnya hidup: `konsultasi_delete`, `aktifitas_delete_rest`, `aktifitas_delete`, `aktifitas_delete_point`, `cpoint_delete_rest`, `cpoint_delete_all` `[KODE]`. Usulan: tetap dipasang, sama seperti controller kembar di tahap 2 `[USULAN]`.

**Tidak dicatat:** membuka, mencari, mencetak, mengekspor, serta Master Employee dan Master Divisi.

## 3. Kebutuhan fungsional tambahan

| ID | Kebutuhan | Sumber |
|---|---|---|
| LOG4-FR-01 | Catatan menampilkan nama data master, bukan ID. Kode akun menampilkan kode dan namanya. | LOG-FR-04, `[USULAN]` |
| LOG4-FR-02 | Perubahan baris rincian ditulis per baris: aktifitas dalam produk, check point, PIC, referensi, dan alamat tagihan customer. | LOG-FR-04 |
| LOG4-FR-03 | Data customer dan PIC ditampilkan apa adanya, termasuk KTP, NPWP, telepon, email, dan alamat. Tidak ada yang disensor. | `[REQ]` user 24-12-2026, P-02 |
| LOG4-FR-04 | Hapus menyimpan isi lengkap data sebelum dihapus. | LOG-FR-04 |
| LOG4-FR-05 | Tombol Riwayat ada di tujuh daftar master, hanya untuk pemilik izin `Activity_Log.View`. | LOG-FR-08, LOG-FR-09 |

## 4. Kebutuhan non-fungsional tambahan

| ID | Kategori | Kebutuhan |
|---|---|---|
| LOG4-NFR-01 | Integritas, tabel InnoDB | Sama seperti tahap sebelumnya: log gagal, data ikut batal. |
| LOG4-NFR-02 | Integritas, tabel MyISAM | Baris log **disisipkan lebih dulu**. Bila gagal, data tidak ditulis sama sekali. Sesudah data ditulis, baris itu dilengkapi dengan nilai sebelum dan sesudah. `[USULAN]`, P-01 |
| LOG4-NFR-03 | Perilaku lama | Cara simpan, penomoran, dan penghapusan tidak berubah. |

Akibat LOG4-NFR-02 yang perlu diterima: bila penulisan data gagal **sesudah** baris log tersisip, tersisa catatan untuk perubahan yang tidak jadi. Tabel MyISAM memang tidak bisa dibatalkan.

## 5. Temuan di kode

| ID | Temuan `[KODE]` | Dampak | Usulan |
|---|---|---|---|
| T-01 | Master Employee dan Master Divisi hanya punya tombol lihat. Alamat tambah, ubah, dan hapus memanggil `getAcccesmenu`, yang tidak didefinisikan di aplikasi. | Tidak ada perubahan data yang bisa dicatat lewat layar. | Tidak dipasang (P-03) |
| T-02 | `employees` di database aplikasi adalah **view di atas tabel `users`**, dan `Employees::delete` menghapus lewat view itu. Sekarang gagal lebih dulu karena T-01. | Bila `getAcccesmenu` suatu saat dibuat, hapus karyawan akan menghapus **akun login**. | Dilaporkan; di luar tahap ini |
| T-03 | Bagian simpan (POST) `Employees::add` dan `edit` tidak memeriksa izin. Belum diuji apakah penulisannya berhasil. | Alamatnya bisa dipanggil pengguna yang sudah login. | Dilaporkan; di luar tahap ini |
| T-04 | `master_konsultasi`, `master_aktifitas`, `master_kategori` memakai MyISAM. | Transaksi di kode tidak membatalkan apa pun. | LOG4-NFR-02 |

## 6. Risiko

| Risiko | Penanganan |
|---|---|
| Data pribadi (termasuk KTP) tersimpan permanen di log dan terbaca oleh pemilik izin lihat log | Diterima user (P-02). Izin `Activity_Log.View` diberikan hanya kepada yang berhak. |
| Fungsi master produk dan aktifitas saling menulis tabel yang sama | Diuji per fungsi di database sementara |
| Database lokal berbeda dari server, termasuk engine tabel | Cek engine di server sebelum deploy |

## 7. Pembagian pengerjaan `[USULAN]`

| Bagian | Isi |
|---|---|
| 4A-1 | Master Lab, Master Tenaga Ahli, Subcont Perusahaan |
| 4A-2 | Master Customer |
| 4A-3 | Master Produk, Master Aktifitas, Master Kategori |

**Kriteria terima tiap bagian:** semua kejadian di bagian 2 menghasilkan catatan yang benar; log yang sengaja digagalkan tidak meninggalkan perubahan data; tes berjalan di database sementara; uji browser; data uji dibersihkan.

## 8. Pertanyaan untuk user

| ID | Pertanyaan | Usulan |
|---|---|---|
| P-01 | Untuk tabel MyISAM: pakai cara "log dulu" (LOG4-NFR-02), atau tabelnya diubah ke InnoDB? | **Disetujui 24-12-2026:** log dulu. Mengubah engine adalah perubahan skema yang harus dijalankan juga di server. |
| P-02 | KTP disensor, sedangkan NPWP, telepon, email, alamat tampil? | **Dijawab user 24-12-2026: tidak perlu disensor.** |
| P-03 | Master Employee dan Divisi dikeluarkan dari daftar? | **Disetujui 24-12-2026:** ya, karena tidak ada aksi yang bisa dicatat |
| P-04 | Dikerjakan per bagian (4A-1 sampai 4A-3) atau sekaligus? | **Disetujui 24-12-2026:** per bagian |

## 9. Riwayat perubahan

| Versi | Tanggal | Perubahan |
|---|---|---|
| draf 1 | 24-12-2026 | Analisis sembilan modul master, cakupan, temuan, dan mockup |
