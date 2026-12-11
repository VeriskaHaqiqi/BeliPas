# BeliPas v2 — integrasi lokal yang siap dicoba

Tya memilih memakai v2 terlebih dahulu. Paket aktif adalah **belipas-xgb-v2**, 7 seri komoditas pada agregat pasar tradisional Jawa Timur, sumber PIHPS Bank Indonesia dan satuan kg. Identitas v2 dipertahankan; model tidak dilatih ulang atau diganti namanya menjadi v3.

## Hasil integrasi nyata

- CSV asli: 7.140 baris dari 2 Januari 2023 sampai 27 November 2026; 1.020 observasi tiap seri.
- SHA-256 input cocok dengan run summary asli: `5780d681d6ac71f0c8e9ee0c93a5c3e82ec15ed6ab436288faf75e011df3ac59`.
- 49 file model dan 7 metadata disalin tanpa perubahan byte ke folder release privat baru. Sumber asli di drive D tidak diedit.
- AST fungsi features/predict/load_data/err serta lag/window/horizon identik dengan kode training v2.
- Seluruh 3.290 baris holdout diperiksa untuk selected, XGBoost, persistence dan moving average. Selisih absolut terbesar terhadap hasil tersimpan: `7.275957614183426e-12` rupiah.
- Artifact mencatat XGBoost training 3.4.1; runtime lokal 3.2.0. Kompatibilitas dibuktikan melalui reproduksi seluruh holdout dan 49 forecast pada tanggal acuan, bukan diasumsikan dari nomor versi.
- `release.json` menyimpan model version v2, checksum artifact/kode, sumber/unit/cakupan, metrik test dan laporan kompatibilitas.
- Impor HTTP Admin, batch Python nyata, provider Laravel, evaluasi serta rekomendasi Admin/User diuji bersama. Saat batch live gagal karena harga hari ini belum ada, bundle historis lama tetap utuh; provider menolak replay pada production.

Hasil akhir: **94 tes PHP / 707 assertions**, **9 tes Python**, format Pint dan git diff check lulus. Build tampilan sebelumnya juga berhasil; perubahan v2 tidak mengubah source bundle JavaScript/Tailwind.

## Berkas lokal privat

| Isi | Lokasi |
| --- | --- |
| CSV sumber | `D:/SEM 5/BeliPas/storage/app/private/data/observed_v2.csv` |
| Hasil training asli | `D:/SEM 5/BeliPas/storage/app/private/outputs/evaluasi_v2` |
| Release siap integrasi | `storage/app/private/releases/belipas-xgb-v2` |
| Bundle aktif | `storage/app/private/forecasts/current.json` |
| Database lokal tersendiri | `storage/app/private/local-v2.sqlite` |
| Akun percobaan | `storage/app/private/AKUN_LOKAL.txt` |
| Path tes privat | `storage/app/private/local-v2-input.json` |

Semua berkas tersebut dan `.env` diabaikan Git. Dataset, model, database dan password tidak menjadi bagian perubahan kode yang akan di-commit.

## Cara mencoba untuk Tya

1. Buka `http://127.0.0.1:8012/login` di Chrome. Jika server berhenti, klik dua kali `BUKA_BELIPAS_LOKAL.cmd` dari folder proyek dan biarkan jendelanya terbuka.
2. Buka `storage/app/private/AKUN_LOKAL.txt`. Salin email/password pada bagian ADMIN. Akun ini hanya untuk aplikasi percobaan lokal, bukan akun Supabase atau akun GitHub.
3. Setelah masuk, periksa Data Harga, Monitoring Forecasting, Evaluasi, Recommendation Engine, Pengguna UMKM, Admin & Hak Akses, Log & Audit, serta Profil.
4. Logout, lalu masuk dengan bagian USER pada file akun untuk memeriksa dashboard, detail, forecast dan rekomendasi User.

Data v2 sudah diimpor. Mengunggah file yang sama lagi akan ditolak sebagai duplikat. Seluruh hasil tanggal 27 November diberi label **REPLAY HISTORIS**. Tidak ada harga tanggal baru yang dikarang agar aplikasi terlihat live.

## Reproduksi teknis pada salinan baru

Pasang dependensi Laravel/Node menurut lockfile dan Python menurut `ml/requirements.txt`. Untuk paket v2 ini, kompatibilitas runtime tetap harus diperiksa bila runtime berubah. Jangan menimpa folder output lama.

```powershell
python ml/package_legacy_release.py --data "D:/SEM 5/BeliPas/storage/app/private/data/observed_v2.csv" --training "D:/SEM 5/BeliPas/storage/app/private/outputs/evaluasi_v2" --legacy-code "D:/SEM 5/BeliPas/storage/app/private/train.py" --output storage/app/private/releases/belipas-xgb-v2 --scope-type province
```

Perintah menolak folder output yang sudah ada dan input yang berbeda dari checksum training. Tidak menyalin CSV ke release. Metadata model lama yang tidak memiliki `model_version` memakai identitas release tervalidasi saat inference; tanpa identitas versi, inference ditolak.

Konfigurasi `.env` percobaan lokal memakai `APP_ENV=local`, `DB_CONNECTION=sqlite`, `DB_DATABASE` path absolut `storage/app/private/local-v2.sqlite`, `SESSION_DRIVER=file`, `CACHE_STORE=file`, `BELIPAS_ML_MODE=batch`, `BELIPAS_ML_ALLOW_REPLAY=true`, path Python dan path release/bundle privat. Buat APP_KEY acak tersendiri. Jangan memakai konfigurasi ini untuk production.

Setelah membuat file SQLite kosong dan meninjau bahwa target benar-benar database lokal tersebut:

```powershell
php artisan migrate
php artisan belipas:prepare-local-v2 --csv="D:/SEM 5/BeliPas/storage/app/private/data/observed_v2.csv" --as-of=2026-11-27
```

Perintah setup dibatasi ke lingkungan local dan file SQLite khusus itu. Ia menolak database yang sudah terisi; tidak mereset akun/harga lama. Password acak hanya disimpan pada file privat akun lokal, bukan output terminal. Untuk mengulang batch tanpa impor:

```powershell
php artisan ml:refresh --historical-replay --as-of=2026-11-27
```

## Validasi otomatis

```powershell
php vendor/phpunit/phpunit/phpunit --configuration phpunit.xml --no-progress
python -m unittest discover -s ml/tests -v
python scripts/smoke_local_v2.py
```

`LocalV2IntegrationTest` membaca `storage/app/private/local-v2-input.json` berisi key `csv`, `release`, `python` dengan path lokal. Ia memakai SQLite in-memory dan menjalankan Python sungguhan. Bila paket privat tidak dipasang, hanya tes privat tersebut yang di-skip; tes publik lainnya tetap berjalan tanpa dataset privat.

Smoke test HTTP memakai akun percobaan dari file privat, memeriksa login dengan CSRF, halaman Admin/User dan logout. Ia hanya memakai `127.0.0.1:8012`, tanpa mencetak password/cookie/token. Opsi `--save-previews` menghasilkan salinan HTML read-only pada folder privat untuk pemeriksaan visual; salinan itu bukan halaman aplikasi aktif.

Bug login antarperan yang ditemukan pada smoke test sudah diperbaiki: intended URL harus berasal dari origin aplikasi dan cocok dengan role/subrole; tujuan lintas role, host luar, atau route tidak dikenal kembali ke dashboard peran.

## Batas penerimaan

MVP lokal dengan data v2 historis sudah terhubung. Untuk menyatakan layanan production selesai, masih diperlukan staging Supabase/PostgreSQL, data harian terbaru dari sumber/cakupan yang sama, pengujian live, review/merge dengan akun Tya, dan deployment. V2 ini tetap dapat dipakai tanpa menunggu v3; tidak semua seri katalog lain otomatis didukung forecasting.
