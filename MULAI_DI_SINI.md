# Panduan Tya — BeliPas v2 siap dicoba

Kita memakai model v2 milikmu sesuai pilihanmu. Aplikasi lanjutan berada di folder `belipas-admin-completion`, bukan salinan lama di drive D.

## Mulai dari sini

1. Buka [halaman masuk BeliPas lokal](http://127.0.0.1:8012/login) di Chrome. Halamannya sudah dibuka saat pemeriksaan.
2. Buka [akun lokal](storage/app/private/AKUN_LOKAL.txt). Salin email dan password pada bagian **ADMIN**, lalu klik Masuk. Ini akun percobaan lokal, bukan akun GitHub atau Supabase.
3. Kamu bisa membuka Manajemen Data Harga, Monitoring Forecasting, Evaluasi, Recommendation Engine, Pengguna UMKM, Admin & Hak Akses, Log & Audit serta Profil.
4. Untuk mencoba sisi UMKM, Logout lalu gunakan bagian **USER** pada file akun.

Kalau halaman tidak bisa dibuka setelah komputer atau server berhenti, buka folder proyek melalui File Explorer, lalu klik dua kali **BUKA_BELIPAS_LOKAL.cmd**. Biarkan jendela server tetap terbuka selama memakai aplikasi.

## Yang sudah terpasang

- 7.140 harga dari CSV milikmu, tujuh komoditas, pasar tradisional Jawa Timur.
- Release model **belipas-xgb-v2**, 49 model H+1 sampai H+7, evaluasi asli dan satu sumber forecast untuk Admin/User.
- Upload CSV beserta validasi/riwayat, manajemen akun/peran, audit, dan riwayat batch.
- Database percobaan terpisah di komputer ini. Data asal pada `D:/SEM 5/BeliPas` tidak diubah.

Tanggal data terakhir 27 November 2026. Hasil diberi label **REPLAY HISTORIS**, sehingga kamu bisa menguji aplikasi tanpa menganggapnya ramalan hari ini. File CSV yang sama tidak perlu diunggah lagi karena sudah diimpor.

## Soal GitHub

Belum ada commit, push, PR atau merge dari pekerjaan ini. Perubahan masih di branch lokal `feature/admin-mvp-completion`; pekerjaan ini belum menambahkan contributor GitHub baru.

Nanti gunakan akunmu untuk menyimpan dan mengirim perubahan. Buka GitHub Desktop → File → Add local repository → pilih folder proyek ini. Periksa nama/email pada File → Options → Git sebelum commit. Jangan menambahkan identitas Codex/OpenAI/bot sebagai author atau Co-authored-by. Panduan atribusi: [GitHub Docs](https://docs.github.com/en/account-and-profile/how-tos/contribution-settings/troubleshooting-missing-contributions).

Jangan ikutkan `.env`, file akun, database, CSV atau model privat. Berkas privat yang dibuat di sini sudah diabaikan Git. Kita bisa memandu langkah commit dan PR satu per satu setelah kamu selesai mencoba.

## Yang masih perlu sebelum dipakai online

Koneksi dan pengujian Supabase staging, data harga terbaru untuk forecast live, serta deployment belum dilakukan. Fitur laporan harga pengguna, notifikasi/konten dan permission granular tetap backlog sesuai keputusan MVP.

[Rincian integrasi v2](docs/V2_LOCAL.md) · [Pemetaan seluruh requirement](docs/ADMIN_COMPLETION.md)
