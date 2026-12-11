# Operasional inference BeliPas

## Pendekatan yang diimplementasikan

Batch file, bukan HTTP API. `php artisan ml:refresh` membaca tabel harga melalui koneksi Laravel yang sudah dikonfigurasi, mengekspor CSV sementara, menjalankan Python, lalu menerbitkan satu bundle JSON secara atomik. Permintaan halaman hanya membaca bundle dan memvalidasi harga acuannya. Python tidak menerima kredensial database dan tidak menulis `price_records`.

Default tetap `NullForecastProvider` dengan `BELIPAS_ML_MODE=unconfigured`. Integrasi diaktifkan secara eksplisit melalui `BELIPAS_ML_MODE=batch`. Mock tetap terbatas pada local/testing. Replay juga ditolak pada production walaupun flag replay diaktifkan.

## Prasyarat dan artifact

Pembaruan Admin Desember 2026: jalankan migration tambahan Admin terlebih dahulu di staging. Impor operasional sekarang tersedia di `/admin/prices`, dengan kontrak pada [status Admin](ADMIN_COMPLETION.md). Sumber/unit/scope untuk ekspor dibaca dari release, bukan label sumber yang diganti secara manual. Riwayat batch dan impor tersedia di `/admin/audit`.

- Laravel 12, PHP 8.2+, PostgreSQL dan driver PDO PostgreSQL.
- Python 3.11, dengan versi dependensi di `ml/requirements.txt`. Runtime yang diverifikasi: Windows Python 3.11.9 dan image Linux Python 3.11.
- Release privat berisi `release.json` dan `models/<commodity>__<market>/metadata.json,h1.json,...,h7.json`.
- Shared disk lokal antara worker batch dan Laravel; folder bundle harus dapat ditulis worker, dibaca Laravel, dan berada di luar `public/`.
- Artifact, CSV, `.env`, dan bundle tidak diunggah ke Git. Salurkan artifact privat ke PIC deployment, lalu cocokkan SHA-256 arsip dan manifest.

## Instalasi native

```sh
python3.11 -m venv ml/.venv
ml/.venv/bin/python -m pip install -r ml/requirements.txt
ml/.venv/bin/python -m unittest discover -s ml/tests -v
```

Windows memakai `py -3.11 -m venv ml/.venv` lalu `ml/.venv/Scripts/python.exe`. Untuk path Windows dalam `.env`, gunakan slash maju, misalnya `BELIPAS_ML_PYTHON="C:/Program Files/Python311/python.exe"`.

Pasang release privat pada path tetap, lalu konfigurasi environment deployment sesuai target yang disepakati tim:

```dotenv
BELIPAS_ML_MODE=batch
BELIPAS_ML_PYTHON=/srv/belipas/ml/.venv/bin/python
BELIPAS_ML_TRAINING_PATH=/srv/belipas/private/models/belipas-xgb-v3
BELIPAS_ML_BUNDLE_PATH=/srv/belipas/storage/app/private/forecasts/current.json
BELIPAS_ML_ALLOW_REPLAY=false
BELIPAS_ML_MAX_AGE=172800
```

`BELIPAS_ML_TRAINING_PATH` menunjuk folder yang memiliki `release.json`, bukan subfolder `models`. Setelah perubahan environment, PIC deployment memperbarui config cache Laravel pada lingkungan target.

## Menjalankan dan menjadwalkan

Untuk live, masukkan harga tercatat hari itu melalui alur Admin terlebih dahulu, lalu:

```sh
php artisan ml:refresh
```

Worker menolak input tanpa harga acuan hari ini, model/satuan/sumber tidak cocok, artifact berubah, atau seri release yang tidak memiliki input cukup. Seluruh batch gagal tanpa mengganti bundle lama jika satu seri gagal. File lama yang sudah kedaluwarsa atau berbeda dari harga terbaru tetap ditolak Laravel. Ini menghasilkan keadaan “prakiraan belum tersedia”, bukan angka pengganti.

Untuk pengujian historis **hanya local/testing**, gunakan konfigurasi terpisah:

```dotenv
APP_ENV=testing
BELIPAS_ML_MODE=batch
BELIPAS_ML_ALLOW_REPLAY=true
```

```sh
php artisan ml:refresh --historical-replay --as-of=2026-11-27
```

Contoh cron Linux setelah proses impor harga selesai, disiapkan PIC hosting (tidak diaktifkan otomatis oleh repository):

```cron
15 14 * * 1-5 cd /srv/belipas && /usr/bin/flock -n /tmp/belipas-ml.lock /usr/bin/php artisan ml:refresh >> storage/logs/ml-batch.log 2>&1
```

Waktu cron mengikuti timezone server; sesuaikan agar berjalan setelah data harga masuk. Jangan memasang cron replay di production. Pantau exit code dan log; jangan menganggap adanya file lama sebagai bukti batch terbaru berhasil.

## Image inference CPU

```sh
docker build -t belipas-ml-batch:v3 -f ml/Dockerfile ml
docker run --rm --network none \
  --mount type=bind,source=/srv/belipas/private/input,target=/input,readonly \
  --mount type=bind,source=/srv/belipas/private/models/belipas-xgb-v3,target=/models,readonly \
  --mount type=bind,source=/srv/belipas/storage/app/private/forecasts,target=/output \
  belipas-ml-batch:v3 --data /input/observed.csv --training /models --output /output/current.json
```

Image berjalan sebagai UID 65532. Folder output Linux harus memberi UID tersebut izin tulis. Image tidak memiliki database credentials, tidak membuka port, dan inference dapat berjalan tanpa jaringan. `ml:refresh` memakai interpreter native; contoh Docker adalah jalur worker alternatif dengan input CSV yang sama, bukan dijalankan bersamaan untuk target output yang sama.

## Kontrak bundle v1

Top-level: `schema=belipas.forecast-bundle.v1`, `mode=live|historical_replay`, `model_version`, `generated_at` ISO UTC, `source_sha256`, `release_sha256`, dan `series`.

Setiap seri: `run_key`, `commodity_code`, `market_code`, `market_scope_type`, `unit`, `source_name`, `source_last_date` ISO, `current_price`, `model_version`, `generated_at`, boolean `is_mock` dan `is_historical_replay`, serta tepat tujuh `predictions`. Setiap prediksi memuat horizon 1–7, tanggal acuan+horizon hari kalender, dan harga numerik positif finite. `evaluation` memuat metrik holdout, periode, jumlah pasangan origin-horizon, dan perbandingan metode.

Laravel mencocokkan kode komoditas/pasar, scope, satuan, sumber, tanggal dan harga terbaru dengan database. Agregat provinsi tidak boleh dikonsumsi sebagai forecast satu pasar. Bundle rusak, duplikat, kedaluwarsa, atau salah identitas menghasilkan null. Metrik yang tidak tersedia tidak dibuat-buat.

## Serah terima dan smoke test hosting

PIC infrastruktur menyiapkan hosting/database/environment; Nay mengoperasikan Laravel; Tya menyerahkan release, dependensi, kontrak, dan membantu pengujian inference. Penunjukan PIC deployment akhir tetap keputusan tim.

1. Cocokkan commit kode, checksum artifact, runtime, dan daftar seri yang disepakati.
2. Periksa target database sebelum operasi apa pun. Uji di staging tersendiri; pekerjaan ini tidak mengubah Supabase Production.
3. Jalankan batch sekali dan pastikan exit 0, bundle baru terbit, serta jumlah harga tercatat tidak berubah.
4. Login; periksa Beranda, Detail, Prakiraan, Rekomendasi dan Evaluasi, termasuk unit/scope/tanggal/model version.
5. Uji bundle hilang/rusak dan referensi harga berubah: hasil harus menjadi belum tersedia.
6. Uji replay ditolak di production. Aktifkan jadwal live hanya setelah target, data harian, dan scope disepakati.

Belum ada deployment publik atau smoke test hosting dalam pekerjaan lokal ini. Untuk rollback operasional, nonaktifkan batch melalui `BELIPAS_ML_MODE=unconfigured`; jangan reset harga tercatat. Jika mengganti release, pertahankan salinan release/bundle sebelumnya dan cocokkan config cache.
