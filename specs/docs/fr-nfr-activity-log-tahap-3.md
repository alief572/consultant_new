# Konsep Activity Log Tahap 3: Penjualan

- **Versi:** draf 1, 24-12-2026
- **Status:** disetujui user 24-12-2026, P-01 sampai P-04 memakai usulan. 3A, 3B, dan 3C sudah dibangun.
- **Sumber permintaan:** `docs/requests.md` REQ-01, REQ-02, REQ-04
- **Konsep induk:** `docs/fr-nfr-activity-log.md`. Kebutuhan LOG-FR dan LOG-NFR di sana tetap berlaku; dokumen ini hanya menambah yang khusus tahap 3.
- **Mockup:** `ui-mockup/activity-log-tahap-3.html`
- **ERD:** tidak berubah. Tahap 3 memakai tabel `activity_logs` dari tahap 1.

| Penanda | Arti |
|---|---|
| `[REQ]` | Diminta atau disetujui user |
| `[KODE]` | Terbaca di kode atau database lokal pada 24-12-2026 |
| `[USULAN]` | Usulan analis, belum dinyatakan user |

---

## 1. Ringkasan

Tahap 3 mencatat perjalanan dokumen penjualan, sebelum ada uang keluar.

```
Penawaran ──> Appr Penawaran ──> Deal ──> SPK ──> Appr SPK ──> Project Budgeting ──> Appr Project Budgeting
                                                   │
                                                   ├─ Sales & Konsultan
                                                   ├─ Project Leader
                                                   ├─ Manager Sales
                                                   └─ Direktur
```

Bagi pengguna, yang berubah hanya tombol **Riwayat** pada daftar. Form dan urutan persetujuan tetap sama.

## 2. Cakupan pencatatan

Nama modul mengikuti judul menu `[USULAN]`.

| Modul di log | Kejadian | Aksi | Fungsi `[KODE]` |
|---|---|---|---|
| Penawaran | Buat, revisi, hapus (konsultasi) | Tambah, Ubah, Hapus | `save_penawaran`, `update_penawaran`, `del_penawaran` |
| Penawaran | Buat, ubah, hapus (non konsultasi) | Tambah, Ubah, Hapus | `save_`, `update_penawaran_non_konsultasi`, `del_penawaran_non_kons` |
| Penawaran | Tandai Deal | Setujui | `deal_penawaran`, `deal_penawaran_non_kons` |
| Appr Penawaran | Keputusan | Setujui, Tolak | `approve_`, `reject_penawaran` dan versi non konsultasi |
| SPK | Buat, revisi, hapus | Tambah, Ubah, Hapus | `save_spk_penawaran` (lewat `insert_spk_penawaran`), `update_spk_penawaran`, `del_spk`, `save_spk_penawaran_non_konsultasi`, `del_spk_non_kons` |
| SPK | Ubah komisi | Ubah | `update_komisi` |
| Appr SPK Sales & Konsultan | Keputusan | Setujui, Tolak | `approve_spk`, `reject_spk` |
| Appr SPK Project Leader | Keputusan | Setujui, Tolak | `approve_spk`, `reject_spk` |
| Appr SPK Manager Sales | Keputusan | Setujui, Tolak | `approve_spk`, `reject_spk` |
| Appr SPK Direktur | Keputusan | Setujui, Tolak | `approve_spk`, `reject_spk` |
| Project Budgeting | Simpan, hapus | Tambah, Ubah, Hapus | `save_budgeting`, `del_spk_budgeting` |
| Appr Project Budgeting | Keputusan, hapus, simpan | Setujui, Tolak, Hapus, Tambah | `approve_budget`, `reject_budget`, `del_spk_budgeting`, `save_budgeting` |

**Tidak dicatat:** membuka, mencari, mencetak, mengekspor, menu History Penawaran (hanya tampilan), dan `one_time()` di SPK karena tombolnya sudah dikomentari `[KODE]`.

## 3. Kebutuhan fungsional tambahan

| ID | Kebutuhan | Sumber |
|---|---|---|
| LOG3-FR-01 | Perubahan rincian ditulis per baris: aktifitas, akomodasi, others, lab, subcont tenaga ahli, subcont perusahaan, dan termin pembayaran SPK. Baris yang tidak berubah tidak tampil, walaupun aplikasi menghapus dan menulis ulang semua baris. | LOG-FR-04, `[KODE]` |
| LOG3-FR-02 | Revisi penawaran tercatat sebagai Ubah, memuat nomor revisi lama dan baru. | `[KODE]` |
| LOG3-FR-03 | Status di log memakai tulisan layar aslinya, dibedakan per jenis dokumen (lihat T-01). | `[USULAN]` |
| LOG3-FR-04 | Persetujuan SPK menyebut peran penyetuju. Bila satu klik menyetujui sebagai lebih dari satu peran (misalnya Sales dan Konsultan 1), hasilnya satu catatan yang menyebut semuanya. | `[KODE]`, `[USULAN]` |
| LOG3-FR-05 | Tolak SPK menyertakan alasan, dan menampilkan persetujuan mana yang ikut dikosongkan. | LOG-FR-05, `[KODE]` |
| LOG3-FR-06 | Ubah komisi menyertakan alasan yang diisi pengguna. Tabel `kons_tr_spk_komisi_log` tetap ditulis seperti sekarang. | `[KODE]` |
| LOG3-FR-07 | Riwayat Project Budgeting diikat ke **nomor SPK**, bukan ID budgeting, karena ID budgeting berganti setiap simpan (T-02). | `[USULAN]`, P-03 |
| LOG3-FR-08 | Hapus menyimpan isi lengkap dokumen sebelum dihapus. Untuk hapus permanen, log menjadi satu-satunya jejak. | `[KODE]` |
| LOG3-FR-09 | Tombol Riwayat ada di daftar Penawaran (dua jenis), SPK, Project Budgeting, dan enam daftar approval, hanya untuk pemilik izin `Activity_Log.View`. | LOG-FR-08, LOG-FR-09 |
| LOG3-FR-10 | Detail mengelompokkan perubahan: Data dokumen, Rincian item, Termin pembayaran, Persetujuan, Komisi. Kelompok tanpa perubahan tidak tampil. | `[USULAN]` |

## 4. Kebutuhan non-fungsional tambahan

| ID | Kategori | Kebutuhan |
|---|---|---|
| LOG3-NFR-01 | Integritas | Log gagal disimpan membatalkan simpan atau persetujuan (LOG-NFR-01). |
| LOG3-NFR-02 | Transaksi | SPK baru disimpan di dalam transaksi milik model, dan `del_penawaran_non_kons` tidak memeriksa hasil simpan `[KODE]`. Keduanya disesuaikan supaya kegagalan log benar-benar membatalkan. |
| LOG3-NFR-03 | Perilaku lama | Hitungan, status, urutan persetujuan, dan penyimpanan riwayat revisi yang sudah ada tidak berubah. |

## 5. Temuan di kode

| ID | Temuan `[KODE]` | Dampak | Usulan |
|---|---|---|---|
| T-01 | `sts_quot` berarti lain: penawaran konsultasi 1 = Waiting Approval, 2 = Approved, 0 = Rejected (`Penawaran.php:372`). Non konsultasi 1 = Approved, 2 = Rejected (`Penawaran.php:1660`). | Label log yang disamakan akan terbalik. | Label per jenis dokumen (LOG3-FR-03) |
| T-02 | `save_budgeting` menghapus seluruh budgeting SPK itu lalu membuat ID baru. | Riwayat per ID akan terputus di setiap simpan. | LOG3-FR-07 |
| T-03 | `save_budgeting` tidak menghapus baris `kons_tr_spk_budgeting_aktifitas`, dan `del_penawaran` tidak menghapus baris `kons_tr_penawaran_lab`. | Baris tertinggal tanpa induk. | Dilaporkan saja, di luar tahap ini |
| T-04 | `del_penawaran` dan `del_spk` hanya menyembunyikan tombol untuk dokumen yang sudah Deal; fungsinya sendiri tidak memeriksa status. | Pemanggilan langsung bisa menghapus dokumen yang sudah jalan. | Dilaporkan saja; log akan mencatat pelakunya |
| T-05 | `approval_project_budgeting::save_budgeting` tidak dipanggil layar mana pun, tetapi alamatnya hidup. | Sama dengan kasus controller kembar di tahap 2. | Tetap dipasang |

## 6. Risiko

| Risiko | Penanganan |
|---|---|
| Sebagian tombol tidak jalan karena popup gaya lama, seperti yang ditemukan di pembayaran | Diperiksa saat uji browser; dilaporkan, tidak diperbaiki diam-diam |
| Nilai kontrak dan komisi terlihat oleh siapa pun yang punya `Activity_Log.View` | P-02 |
| Database lokal berbeda dari server | Bandingkan struktur tabel sebelum deploy |

## 7. Pembagian pengerjaan `[USULAN]`

| Bagian | Isi | Modul aplikasi |
|---|---|---|
| 3A | Penawaran dan persetujuannya | `penawaran`, `approval_penawaran` |
| 3B | SPK, komisi, dan empat persetujuan | `spk_penawaran`, `approval_spk_*` |
| 3C | Project Budgeting dan persetujuannya | `project_budgeting`, `approval_project_budgeting` |

**Kriteria terima tiap bagian:** semua kejadian di bagian 2 menghasilkan catatan yang benar; log yang sengaja digagalkan membatalkan data; tes berjalan di database sementara; uji browser; data uji dibersihkan.

## 8. Pertanyaan untuk user

| ID | Pertanyaan | Usulan |
|---|---|---|
| P-01 | Dikerjakan per bagian (3A, 3B, 3C) atau sekaligus? | Per bagian, mulai 3A |
| P-02 | Komisi dan nilai kontrak ditampilkan di log, atau disensor? | Ditampilkan. Izin lihat log diatur admin; bila disensor, tujuan mencatat perubahan komisi hilang. |
| P-03 | Riwayat Project Budgeting diikat ke nomor SPK? | Ya |
| P-04 | Riwayat SPK ikut memuat penawarannya? | Terpisah, sama seperti expense report di tahap 2 |

## 9. Riwayat perubahan

| Versi | Tanggal | Perubahan |
|---|---|---|
| draf 1 | 24-12-2026 | Analisis sembilan modul penjualan, cakupan, temuan, dan mockup |
