# Serah terima bagian ML — Tya

## Hasil teknis

Model `belipas-xgb-v3` dilatih dan dievaluasi untuk 21 varian PIHPS, agregat pasar tradisional Jawa Timur (`JATIM_TRADISIONAL`, scope `province`). Setiap varian mendukung H+1 sampai H+7 hari kalender. Lihat [evaluasi](ML_EVALUATION.md) dan [operasional deployment](ML_DEPLOYMENT.md).

| Kewajiban Tya | Implementasi / bukti |
|---|---|
| Dataset, missing, duplikasi, outlier | `ml/audit_data.py`; 21.418 observasi aktual; tidak mengarang target, menghapus outlier, atau menggandakan tanggal |
| Preprocessing dan feature engineering | `ml/train.py`; lag, rolling, fitur kalender; input gap diisi kausal maksimal 4 hari, target tidak diisi |
| Split kronologis dan anti-leakage | Train sebelum validation 2026-02-01; calibration 2026-05-11; test mulai 2026-07-16; batas target dipisahkan; tes perubahan masa depan |
| XGBoost dan baseline | Dua konfigurasi XGBoost per horizon, baseline harga terakhir dan MA7; pemilihan hanya memakai MAE validasi |
| Evaluasi | MAE/RMSE/MAPE pada holdout; metrik tiap seri dan metode berada dalam release dan laporan |
| Artifact dan metadata | 147 model XGBoost JSON, 21 metadata seri, `release.json` dengan hash artifact/kode/input dan versi runtime |
| Inference konsisten training | `ml/forecast.py` menggunakan `features()` dan `predict()` dari modul training |
| Input/output dan mekanisme integrasi | `ml/batch.py`, bundle v1, `FileForecastProvider`, `php artisan ml:refresh` |
| Validasi dan rekomendasi | Tujuh horizon/date/finite, referensi database, unit, scope; memakai RecommendationService yang ada |
| Dokumentasi deployment | Dependensi dipin, Dockerfile CPU non-root, operasi batch, jadwal contoh, penanganan error dan rollback |

## Scope untuk review tim

Katalog awal memiliki tujuh model. Release v3 memperluas kesiapan teknis ke seluruh 21 varian yang sekarang punya data lokal: enam beras, dua sapi, ayam, telur, bawang merah/putih, empat cabai, tiga minyak goreng, dua gula. Ini adalah **varian resmi**, bukan 21 kelompok pangan yang berbeda.

Usulan scope yang siap diuji adalah 21 varian / satu agregat provinsi / tujuh horizon. Persetujuan scope MVP oleh tim belum dicatat; dokumen ini tidak mengklaim persetujuan Nay atau PIC infrastruktur. Jika tim memilih subset, buat release subset yang eksplisit; batch tidak boleh diam-diam melewati seri gagal.

## Keterbatasan dan klaim yang tepat

- Demo yang diverifikasi menggunakan **replay historis acuan 27 November 2026**, bukan prediksi live.
- Model terpilih merupakan strategi per seri/horizon. Sebagian memakai baseline harga terakhir; jangan menyebut seluruh hasil sebagai XGBoost murni atau mengklaim XGBoost selalu unggul.
- MAPE adalah galat, bukan persentase akurasi atau jaminan keuntungan belanja. Backtest tidak menjamin performa masa depan.
- Tidak ada harga pasar individual yang diturunkan dari agregat Jawa Timur. Minyak memakai liter sesuai metodologi PIHPS; varian lain kg. Metadata beranda PIHPS memiliki perbedaan label minyak, yang dicatat dalam audit sumber privat; tidak ada konversi angka harga.
- Beras Bawah II memiliki dua tanggal lebih sedikit; tidak diisi menjadi harga tercatat.
- Artifact/data diserahkan privat dan tidak masuk Git. Hak penggunaan sumber PIHPS tetap perlu ditinjau tim sebelum redistribusi publik.

## Status penyelesaian

Bukti verifikasi lokal: 52 tes Laravel / 336 assertion, tujuh tes Python, dan 65 halaman HTTP berhasil (Beranda, Rekomendasi, serta Detail/Prakiraan/Evaluasi untuk 21 varian). `ml:refresh` mengekspor 21.418 harga dari PostgreSQL testing dan menghasilkan 147 prediksi. Jumlah harga tercatat tetap 21.418. Image Linux CPU diuji non-root tanpa jaringan; nilai inference cocok dengan Windows dalam toleransi Rp0,05. Replay ditolak ketika environment aplikasi disetel production.

Artifact privat `release-belipas-xgb-v3.zip` (release + model JSON, tanpa CSV atau kredensial) memiliki SHA-256 `74b996338ea6f5f8be081bf8e478cf28b3c49ef8a1b86b41cc05a17d2e7e27e7`.

Bagian teknis ML dan integrasi lokal siap **Review**: training, artifact, inference batch, provider Laravel, evaluasi, dokumentasi dan pengujian tersedia. Berikutnya adalah review/merge melalui alur Git tim, konfirmasi scope, pemasangan release di hosting yang dipilih tim, lalu smoke test bersama. Tidak ada akses atau perubahan Supabase Production dan tidak ada klaim deployment publik selesai.
