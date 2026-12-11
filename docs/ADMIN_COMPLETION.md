# Status pengembangan Admin — 12 Desember 2026

Basis: repository `VeriskaHaqiqi/BeliPas`, `main` commit `ac09eb709eb29021d8962109fe59180e9bf4a7bd`. Pekerjaan berada pada salinan lokal baru. Belum dipublikasikan atau di-merge. Scope P2 dikonfirmasi Tya tetap backlog. Tya kemudian memilih memakai **v2 yang sudah tersedia**, tanpa menunggu v3. Integrasi v2 lokal dijelaskan di [V2_LOCAL.md](V2_LOCAL.md).

## Pemetaan handoff

| Area | Implementasi / bukti | Batas penyelesaian |
| --- | --- | --- |
| Dashboard | Statistik DB lama dipertahankan; status bundle dan impor terakhir ditambah; tes isolasi demo tetap digunakan | Statistik lokal aktual v2 terverifikasi; staging belum dilakukan |
| Data harga P0 | Upload dan template CSV, validasi tanggal/harga/kode/unit/sumber/scope, duplicate checking, transaksi seluruh file, riwayat sukses/gagal dan pelaksana | CSV v2 7.140 baris berhasil diimpor lokal; harga harian baru tetap diperlukan untuk live |
| Komoditas & pasar | CRUD dipertahankan; pencarian lintas PostgreSQL/SQLite; identitas kode/unit/scope yang punya harga tidak boleh diubah | Mapping tujuh seri v2 aktif sudah cocok dengan release; seri lain tidak otomatis didukung |
| Model & Evaluation | Metadata release read-only, jumlah seri/observasi, periode data dan batas blok, strategi tiap horizon, MAE/RMSE/MAPE dan baseline; metrik bundle lama dipertahankan | Metrik v2 dihitung dari holdout asli; 3.290 baris prediksi berhasil direproduksi |
| Monitoring | Provider sama dengan User, tujuh horizon lama dipertahankan; diagnostik bundle missing/corrupt/stale/replay; seri release tanpa harga tetap muncul sebagai belum tersedia | Replay v2 nyata berhasil untuk tujuh seri; mode live dengan data lama ditolak dengan benar |
| Recommendation | Tetap `UserMarketDataService` dan `RecommendationService` yang sama; tes formula dan penolakan forecast invalid tetap dipakai | Konsistensi Admin/User lolos end-to-end dan smoke test HTTP dengan data v2 |
| Pengguna UMKM | Cari/filter, detail akun, waktu registrasi/login, aktif/nonaktif; tidak dapat mengubah Admin melalui endpoint UMKM | Akun staging belum diuji |
| Verifikasi laporan | Ditunda; tidak ada sumber laporan User operasional yang disepakati | Backlog P2, disetujui Tya |
| Admin & akses | Super Admin, Data/ML, Support; tambah Admin, ubah peran/status; middleware endpoint; larangan mengubah akun sendiri / kehilangan Super Admin terakhir | Admin lama default `super`; pembagian peran tim perlu ditinjau sebelum deployment |
| Notifikasi & konten | Ditunda; tombol notifikasi tetap menyatakan belum tersedia | Backlog P2, disetujui Tya |
| Log & audit | Pelaksana, waktu, route/target dan status akun baru; riwayat impor dan batch ML; tidak menyimpan body request/password | Tidak mencatat seluruh exception Laravel ke DB; rincian error tetap pada log Laravel |
| Profil & logout | Implementasi lama dipertahankan dan dites bersama regresi | Smoke test hosting belum dilakukan |

## Kontrak impor operasional

Enam kolom wajib dengan urutan tepat:

```csv
date,commodity_code,market_code,price,unit,source_name
```

- UTF-8, pemisah koma; BOM awal diperbolehkan. Template tidak mengandung data buatan.
- ISO tanggal `YYYY-MM-DD`, tidak di masa depan menurut Asia/Jakarta. Hari kalender tidak diisi otomatis.
- Harga positif, maksimal 12 digit sebelum desimal dan 2 digit desimal; tidak menerima pemisah ribuan, NaN, infinity atau nilai negatif.
- Komoditas/pasar harus aktif dan kombinasi terdaftar di release. Unit sama dengan komoditas dan release; sumber dan scope pasar sama dengan release.
- Source mengikuti provenance release yang benar-benar sesuai training; kode tidak lagi memaksa label PIHPS untuk semua release. Perubahan provenance/preprocessing tetap memerlukan keputusan tim mengenai retraining.
- Duplikat dalam file atau database membatalkan seluruh impor. Tidak ada penimpaan, perataan, atau pembaruan harga lama otomatis. Kolom `updated_rows` tetap 0. Koreksi data memerlukan alur terpisah yang ditinjau tim.
- Sumber yang berbeda dari riwayat seri juga ditolak. Tanpa release valid, impor dinonaktifkan; mode mock tidak membuka jalur impor.
- Batas 10 MB dan 50.000 baris. Maksimal 20 penjelasan kesalahan baris ditampilkan. `rejected_rows` berarti semua baris yang dibatalkan, bukan hanya baris yang salah.
- File upload tidak dipindah ke folder publik atau repository. Riwayat menyimpan nama file, pelaksana, hasil dan jumlah baris.
- Constraint unik DB tetap melindungi dari impor bersamaan; konflik menggagalkan transaksi dan tidak menimpa harga lama.

## Release dan batch

`BELIPAS_ML_TRAINING_PATH` menunjuk folder berisi `release.json` dengan schema `belipas.model-release.v1`. Checksum artifact diperiksa; setiap seri memerlukan metadata dan h1–h7. Python tetap melakukan pemeriksaan checksum kode dan artifact sebelum inference. Perubahan ini tidak mengedit berkas Python yang masuk checksum release.

`php artisan ml:refresh` memakai metadata sumber/unit/scope release, mengekspor hanya seri yang didukung, dan tetap menjalankan batch Python yang sama. Seri lain di database tidak ikut ekspor. Kekurangan seri/data release menyebabkan batch gagal melalui validasi Python. Mode live menolak tanggal selain hari ini; replay tetap hanya local/testing dengan flag eksplisit. Minimum observasi 180 saat training dan 45 saat inference tetap pada kode Python dan belum diubah berdasarkan asumsi baru.

Lock cache mencegah batch bertumpuk selama 900 detik; timeout Python 600 detik. Gunakan cache bersama pada hosting multi-worker. Riwayat `ml_runs` menyimpan running/success/failed, tanggal acuan, mode, ringkasan dan waktu selesai. Jika proses server dibunuh mendadak, baris running mungkin tertinggal; periksa proses/log sebelum menjalankan ulang. Diagnostik bundle hanya informasi; provider bersama tetap penentu angka yang boleh dipakai.

Tidak menambahkan inference web terpisah atau formula rekomendasi baru. Tidak membuat jadwal batch production otomatis.

## Akses

| Peran | Baca dashboard/katalog/ML/profil | Tulis katalog/impor | Kelola UMKM | Kelola Admin | Audit |
| --- | --- | --- | --- | --- | --- |
| Super Admin | Ya | Ya | Ya | Ya | Ya |
| Data/ML | Ya | Ya | Tidak | Tidak | Ya |
| Support | Ya | Tidak | Ya | Tidak | Ya |
| User / Admin nonaktif | Tidak | Tidak | Tidak | Tidak | Tidak |

Role autentikasi utama tetap `admin` atau `user`; subperan ada di kolom baru `admin_role`. Input publik tidak dapat menetapkan role/subperan. Akun UMKM nonaktif tetap ditolak oleh login dan middleware aktif. Admin baru memakai password minimal 12 karakter, konfirmasi, dan hashing Laravel; tidak ada password default atau email yang dikirim otomatis.

## Database dan validasi

Migration baru: `2026_12_12_000001_add_admin_operations.php`. Menambah `users.admin_role`, `admin_activities`, `ml_runs`; tidak menghapus harga, pengguna atau migration lama. Migration sudah diuji lewat SQLite in-memory. Sudah dijalankan pada SQLite lokal khusus v2; belum pada Supabase/PostgreSQL atau database pengguna. Runtime PHP lokal belum memiliki driver PDO PostgreSQL aktif.

Tes lokal memakai konfigurasi `phpunit.xml` yang memaksa lingkungan testing dan SQLite `:memory:` tanpa `DB_URL`. Kunci APP_KEY yang dicantumkan di konfigurasi ini khusus tes, bukan kunci deployment.

Tes baru mencakup impor dibaca User, rollback CSV, duplikat, tanggal/harga/unit/source/kode salah, release hilang/rusak, izin endpoint, nonaktif akun, larangan eskalasi, hashing password Admin, identitas katalog, halaman evaluasi dan diagnostik bundle. Tes umum memakai Process fake; LocalV2IntegrationTest tambahan mengimpor CSV privat dan menjalankan Python nyata. Sembilan tes Python dijalankan terpisah.

Perbaikan tes lama: schema manual ML ditambah tabel yang sekarang dipakai dashboard; tes User ditambah migration `last_login_at` yang sebelumnya tertinggal. Tampilan User dibangun lewat `npm ci` dan `npm run build`.

## Syarat penerimaan online yang masih terbuka

Hasil verifikasi lokal: **94 tes PHP lulus, 707 assertions**; **9 tes Python lulus**; `npm run build` berhasil. Termasuk satu tes privat end-to-end v2 dengan 75 assertions, tanpa skip pada mesin ini. Smoke test HTTP pada 14 halaman Admin/User, login CSRF dan logout juga lulus. Hasil ini tidak membuktikan koneksi Supabase atau deployment live.

1. Untuk live, peroleh data harian terbaru dengan sumber, satuan, mapping dan preprocessing yang sama seperti release v2. Jika sumber berubah, putuskan retraining; jangan sekadar mengganti label sumber.
2. Siapkan staging terpisah; tinjau Admin lama yang default super dan uji migration PostgreSQL, termasuk constraint/FK dan transaksi impor.
3. Ulangi di staging alur impor dan batch yang sudah lulus lokal, lalu jalankan live batch dengan harga hari berjalan. Replay lokal tidak memenuhi syarat live.
4. Smoke test browser pada Admin dan User: statistik, harga, H+1–H+7, expected change, rekomendasi, evaluasi, status missing/stale/replay, peran, akun nonaktif, profil/password/logout. Uji kegagalan batch tidak mengganti bundle lama.
5. Review perubahan dan identitas commit, push branch dengan akun Tya, buat PR dan merge setelah tim menerima hasil. Deployment dan jadwal batch dilakukan setelah staging lolos.

Folder `_integration/` yang disebut handoff tidak ada pada clone GitHub baru; daftar di salinan lama `D:/SEM 5/BeliPas` juga tidak menemukannya. Salinan lama berada di branch lain dan memiliki perubahan lokal; tidak disentuh. Paket v2 pada salinan lama sudah dipilih Tya sebagai model tahap ini. Model asli tidak diubah; release v2 privat baru dibuat setelah pemeriksaan kompatibilitas.

## Tambahan hasil v2

Replay nyata dan smoke test HTTP membuktikan seluruh halaman Admin/User merespons 200, login dengan CSRF dan logout berfungsi, serta rekomendasi memakai provider/formula yang sama. Bug intended redirect lintas role/subrole diperbaiki dengan validasi origin dan izin route. Akun lokal acak serta database terpisah disiapkan untuk Tya. Label pencarian Admin juga diperbaiki agar tetap terbaca screen reader tanpa mengganggu layout. Pemeriksaan visual Chrome dilakukan pada halaman masuk aktif dan salinan render privat halaman harga/rekomendasi.
