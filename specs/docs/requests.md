# Requests

Append-only capture of raw functional requests. Not a task queue — a request only becomes
a workbook use case once confirmed as a genuine functional need (see `context/document-writer-only/workbook-conventions.md`).


## REQ-01: Modul Activity Log

- **Sumber:** permintaan user di sesi kerja, 23-12-2026
- **Permintaan:** "gua mau ada buat modul activity log untuk project ini, dan referensi nya bisa dari project ini ya C:\xampp\htdocs\labmania"
- **Konsep:** `docs/fr-nfr-activity-log.md` (draf 1)
- **Mockup:** `ui-mockup/activity-log.html`
- **Status:** konsep disetujui 23-12-2026; tahap 1 menunggu pengecekan user

## REQ-02: Konsep dan mockup Activity Log tahap 2

- **Sumber:** permintaan user di sesi kerja, 23-12-2026
- **Permintaan:** "balikkin ke semula, fokus ke analisa dan buat dulu konsep dan mockup sesuai aturan di folder specs, dan taro hasil nya di folder specs"
- **Konsep:** `docs/fr-nfr-activity-log-tahap-2.md` (draf 1)
- **Mockup:** `ui-mockup/activity-log-tahap-2.html`
- **Status:** disetujui 23-12-2026; 2A sudah dibangun

## REQ-03: Daftar modul aktif untuk Activity Log

- **Sumber:** permintaan user di sesi kerja, 23-12-2026
- **Permintaan:** "ok, sekarang analisa dulu mana modul yang aktif buat jadi list modul yang akan dikerjakan otomatis simpan log nya"
- **Hasil:** `docs/daftar-modul-activity-log.md` (draf 1)
- **Status:** dipakai sebagai cakupan plan issue 2

## REQ-04: Plan implementasi dan checkpoint Activity Log

- **Sumber:** permintaan user di sesi kerja, 23-12-2026
- **Permintaan:** "sekarang buatkan dulu file md plan implementation nya, sama file md untuk simpan checkpoint nya ya"
- **Hasil:** `pm/issues/2-activity-log-rollout/plan.md` dan `checkpoint.md`
- **Status:** plan disetujui 23-12-2026

## REQ-05: Konsep dan mockup Activity Log tahap 4B

- **Sumber:** permintaan user di sesi kerja, 24-12-2026
- **Permintaan:** "Ya, lanjut 4B"
- **Konsep:** `docs/fr-nfr-activity-log-tahap-4b.md` (draf 1)
- **Mockup:** `ui-mockup/activity-log-tahap-4b.html`
- **Status:** disetujui 24-12-2026; 4B-1 sampai 4B-3 sudah dibangun

## REQ-06: Search menu di sidebar

- **Sumber:** permintaan user di sesi kerja, 29-12-2026
- **Permintaan:** "gua rencana mau adain fitur search di sidebar, supaya user bisa search menu nya tanpa harus lihat menu nya 1 per 1"
- **Konsep:** `docs/fr-nfr-sidebar-search.md` (draf 1)
- **Mockup:** `ui-mockup/sidebar-search.html`
- **Status:** konsep dan mockup disetujui 29-12-2026; sudah dibangun, menunggu pengecekan user

## REQ-07: Wajib ganti password dan masa berlaku 3 bulan

- **Sumber:** permintaan user di sesi kerja, 02-01-2027
- **Permintaan:** "gua mau adakan fitur untuk maksa user merubah password nya sekarang, dan ini untuk aturan password nya: 1. harus 8 karakter 2. ada huruf besar dan kecil 3. ada angka 4. ada simbol. dan password baru nya itu berlaku selama 3 bulan, jika sudah lewat dari 3 bulan, maka user akan dipaksa untuk ganti password lagi, dan begitu seterusnya"
- **Jawaban user:** minimal 8 karakter; password dari admin langsung berlaku; password baru harus beda dari yang sedang dipakai
- **Konsep:** `docs/fr-nfr-password-expiry.md` (draf 3)
- **Mockup:** `ui-mockup/password-expiry.html`
- **Status:** konsep dan mockup disetujui 02-01-2027; migrasi lokal dan kode selesai, menunggu pengecekan user
