# Konsep Search Menu di Sidebar

- **Versi:** draf 2, 29-12-2026
- **Status:** disetujui user 29-12-2026; sudah dibangun, menunggu pengecekan user.
- **Sumber permintaan:** `docs/requests.md` REQ-06
- **Mockup:** `ui-mockup/sidebar-search.html`
- **ERD:** tidak berubah

| Penanda | Arti |
|---|---|
| `[REQ]` | Diminta user |
| `[KODE]` | Terbaca di kode pada 29-12-2026, belum dijalankan |
| `[USULAN]` | Usulan analis, ada di plan yang disetujui user 29-12-2026 |

---

## 1. Ringkasan

Kotak "Cari menu..." di bagian atas sidebar menyaring menu saat user mengetik. Menu yang cocok tampil bersama nama grupnya, jadi user tidak perlu membuka grup satu per satu.

Penyaringan berjalan di browser. Semua menu sampai 3 tingkat sudah dikirim ke halaman oleh `Menu_generator::build_menus()`, termasuk yang grupnya tertutup, dan sudah disaring sesuai hak akses `[KODE]`. Tidak ada query, endpoint, atau tabel baru.

## 2. Kebutuhan fungsional

| ID | Kebutuhan | Sumber |
|---|---|---|
| SRCH-FR-01 | User bisa mencari menu dari sidebar di semua halaman yang memakai theme admin. | `[REQ]` |
| SRCH-FR-02 | Hasil berubah saat user mengetik. Hanya menu yang cocok tampil, dan grup induknya terbuka. | `[USULAN]` |
| SRCH-FR-03 | Pencarian membaca nama grup dan nama menu. Mengetik nama grup menampilkan semua isinya. | `[USULAN]` |
| SRCH-FR-04 | Jika ada beberapa kata, semuanya harus cocok. Urutan kata dan huruf besar/kecil bebas. | `[USULAN]` |
| SRCH-FR-05 | Jika tidak ada yang cocok, tampil "Menu tidak ditemukan". | `[USULAN]` |
| SRCH-FR-06 | Saat kotak dikosongkan, grup yang terbuka dan menu yang aktif kembali seperti sebelum mencari. | `[USULAN]` |
| SRCH-FR-07 | Saat sidebar diciutkan, kotak search sembunyi dan semua ikon tampil. Saat dibuka lagi, kata kunci dan hasilnya masih ada. | `[USULAN]` |

**Tidak termasuk:** shortcut keyboard, Enter untuk membuka hasil, penanda huruf yang cocok, riwayat pencarian, dan toleransi salah ketik.

## 3. Kebutuhan non-fungsional

| ID | Kategori | Kebutuhan |
|---|---|---|
| SRCH-NFR-01 | Keamanan | Search hanya menyaring menu yang sudah boleh dilihat user. Hak akses tidak berubah. |
| SRCH-NFR-02 | Aksesibilitas | Kotak punya label untuk pembaca layar, pesan kosong dibacakan, dan teks serta fokus terlihat jelas di sidebar gelap. |
| SRCH-NFR-03 | Perilaku lama | Buka/tutup grup, menu aktif, dan sidebar ciut tetap seperti sekarang saat kotak kosong. |

## 4. File yang akan diubah

| File | Perubahan |
|---|---|
| `themes/admin/views/header.php` | Kotak search dan pesan kosong di atas daftar menu |
| `themes/admin/views/footer.php` | Memuat script search |
| `assets/js/sidebar_search.js` (baru) | Pencocokan dan penyaringan menu |
| `assets/css/custom.css` | Tampilan kotak dan aturan sembunyi/tampil |
| `tests/SidebarSearchTest.js` (baru) | Tes aturan pencocokan |

`Menu_generator.php` hanya dirapikan: baris kosong dan ikon Dashboard ganda di atas menu dihapus. Dilacak sebagai issue 7 di `pm/tracker.yaml`.

## 5. Kriteria terima

1. "approval" menampilkan semua isi grup Approval.
2. "spk approval" dan "APPROVAL SPK" memberi hasil yang sama.
3. Kata yang tidak ada menampilkan "Menu tidak ditemukan".
4. Setelah kotak dikosongkan, sidebar sama seperti sebelum mencari.
5. Akun non-admin tidak menemukan menu yang sebelumnya tidak tampil baginya.

## 6. Temuan di luar cakupan

| ID | Temuan `[KODE]` | Dampak | Usulan |
|---|---|---|---|
| T-01 | `Menu_generator.php:136` memeriksa izin grup induk (`$rw`), bukan izin submenu (`$sub`). | User non-admin yang punya izin submenu tetapi tidak punya izin grupnya tidak melihat menu itu, sehingga search juga tidak menemukannya. | Dilaporkan, tidak diperbaiki di sini |

## 7. Riwayat perubahan

| Versi | Tanggal | Perubahan |
|---|---|---|
| draf 1 | 29-12-2026 | Analisis, perilaku, daftar file, dan mockup |
| draf 2 | 29-12-2026 | Desain kotak dirapikan, CSS dan script diberi nomor versi supaya tidak tertahan cache |
