# Daftar Modul Activity Log

Status: draf 1, 23-12-2026, menunggu koreksi user. Analisa saja, belum ada perubahan kode.
Induk: `docs/fr-nfr-activity-log.md`.

## Cara menentukan "aktif"

1. Menunya tampil di sidebar (`application/libraries/Menu_generator.php`: menu dan induknya `status = 1`).
2. Folder modulnya ada di `application/modules/`.
3. Controllernya menulis data (simpan, ubah, hapus, approve, tolak). Modul yang hanya menampilkan data tidak perlu log.
4. Pendukung: tanggal data terakhir di database lokal.

Batasan: semua diambil dari salinan database lokal. Status menu dan tanggal data di server bisa berbeda.

"Otomatis" berarti log tersimpan sendiri saat user melakukan aksi. Caranya memasang pencatatan di tiap fungsi simpan, ubah, hapus, approve, dan tolak, karena nilai sebelum dan sesudah hanya bisa diambil di sana.

## Modul yang perlu log (29, baru 1 yang sudah)

"Data terakhir" kosong berarti tabelnya tidak punya kolom tanggal yang bisa dibaca atau tidak diperiksa.

### Gelombang 1: pengajuan sampai pembayaran (konsep tahap 2)

| Menu | Folder modul | Aksi yang dicatat | Data terakhir |
|---|---|---|---|
| Pengajuan | `kasbon_project` | buat, ubah, hapus, minta approval, request overbudget, bukti penggunaan | 18-11-2026 |
| Appr Pengajuan | `approval_kasbon_project` | approve, tolak | 18-11-2026 |
| Expense Report Project (termasuk Verifikasi Pengembalian Kasbon) | `expense_report_project` | simpan, ubah, ajukan approval, hapus, hapus bukti | 03-11-2026 |
| Appr Expense Report | `approval_expense_report_project` | approve, tolak | 03-11-2026 |
| Appr Overbudget | `approval_kasbon_overbudget` | approve, tolak | 07-10-2026 |
| Appr Request Payment, Appr Finance | `approval_request_payment` | pengajuan bayar, approve, tolak, bayar, jurnal, pengembalian expense | 19-10-2026 (pengajuan), 27-03-2025 (bayar) |

### Gelombang 2: penjualan

| Menu | Folder modul | Aksi yang dicatat | Data terakhir |
|---|---|---|---|
| Penawaran | `penawaran` | buat, ubah, hapus, deal (konsultasi dan non konsultasi) | 21-10-2026 |
| Appr Penawaran | `approval_penawaran` | approve, tolak | 21-10-2026 |
| SPK | `spk_penawaran` | buat, ubah, hapus, ubah komisi | 21-10-2026 |
| Appr SPK, Sales & Konsultan | `approval_spk_sales_konsultan` | approve, tolak | 21-10-2026 |
| Appr SPK, Project Leader | `approval_spk_project_leader` | approve, tolak | 21-10-2026 |
| Appr SPK, Manager Sales | `approval_spk_manager_sales` | approve, tolak | 21-10-2026 |
| Appr SPK, Direktur | `approval_spk_direktur` | approve, tolak | 21-10-2026 |
| Project Budgeting | `project_budgeting` | simpan, hapus | 12-10-2026 |
| Appr Project Budgeting | `approval_project_budgeting` | simpan, hapus, approve, tolak | 12-10-2026 |

### Gelombang 3: master data

| Menu | Folder modul | Aksi yang dicatat | Data terakhir | Log |
|---|---|---|---|---|
| Master Biaya | `master_biaya` | simpan, hapus | 30-08-2026 | **Sudah (tahap 1)** |
| Master Tenaga Ahli | `master_tenaga_ahli` | simpan, hapus | 30-08-2026 | Belum |
| Subcont Perusahaan | `master_subcont_perusahaan` | simpan, hapus | 30-08-2026 | Belum |
| Master Lab | `master_lab` | simpan, hapus | 31-08-2026 | Belum |
| Master Produk | `master_konsultasi` | tambah, ubah, hapus, aktifitas, check point | 20-10-2026 | Belum |
| Master Aktifitas | `master_aktifitas` | tambah, ubah, hapus, check point | 20-10-2026 | Belum |
| Master Kategori | `master_kategori` | tambah, ubah, hapus | | Belum |
| Master Customer | `master_customer` | tambah, ubah, hapus | 20-10-2026 | Belum |
| Master Employee | `employees` | tambah, ubah, hapus | | Belum |
| Master Divisi | `divisions` | ubah, hapus | | Belum |

### Gelombang 4: akses dan lainnya

| Menu | Folder modul | Aksi yang dicatat | Data terakhir |
|---|---|---|---|
| Users | `users` (controller `Setting.php` dan `Users.php`) | buat, ubah, hapus user, ubah hak akses, setup dan reset 2FA, opsional login dan logout | 12-08-2026 |
| Permissions | `permissions` | simpan, hapus | |
| Menus | `menus` | simpan, hapus | 23-12-2026 |
| Laporan Kunjungan | `laporan_kunjungan` | simpan, ubah, hapus, ubah status rencana aksi | 21-10-2026 |

Password, token, dan kunci 2FA disensor sebelum masuk log.

## Tidak perlu log

**Hanya menampilkan data:** History Penawaran, Monitoring Expense Report, Cashflow Project, Consultation Report, Activity Log.

**Tidak tampil di menu, jadi dianggap tidak aktif:**
- Modul sisa ERP pabrik (BOM, produksi, gudang, QC, pengiriman, PR dan PO, costing, budget, dan sejenisnya). Induk menunya tidak aktif atau tidak ada.
- Salinan cadangan: `kasbon_project_backup`, `approval_kasbon_project_backup`.
- Alur SPK lama: `approval_spk_level_1`, `approval_spk_level_2`, `approval_spk_penawaran`, `history_spk_penawaran`.

## Perlu dikonfirmasi

| Kode | Pertanyaan | Kenapa ditanyakan | Usul |
|---|---|---|---|
| M-01 | Di server, pembayaran dilakukan dari menu mana? | Menu Finance (Request Payment, Payment List, Payment) nonaktif di lokal, dan data `payment_approve` terakhir 27-03-2025. | Catat di `approval_request_payment`; tambah `request_payment` atau `pembayaran_material` hanya kalau masih dipakai. |
| M-02 | Apakah ada modul tersembunyi yang tetap dipakai lewat link langsung? | Menu yang tidak tampil gua anggap tidak aktif. | Sebutkan modulnya bila ada. |
| M-03 | Menu Appr Overbudget, Master Divisi, Master Kategori, dan Menus jarang atau tidak terlihat datanya. Tetap dicatat? | Bisa jadi jarang dipakai. | Tetap, biayanya kecil. |
