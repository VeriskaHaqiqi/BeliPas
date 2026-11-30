# Evaluasi ML BeliPas v3

Run lokal 30 November 2026. Dataset: 21.418 harga tercatat, 21 varian, agregat pasar tradisional Jawa Timur. Tidak ada harga prediksi yang digunakan sebagai target tercatat.

Input SHA-256: `3deb1139b8ba20929c7fdc49039da134cc3ba7f2f9e29884a1ec632a0203821a`. Model: `belipas-xgb-v3`; XGBoost `3.2.0`. Artifact privat dapat ditelusuri melalui `release.json` dan hash 168 file model/metadata.

Split tetap: validasi mulai 2026-02-01, kalibrasi mulai 2026-05-11, pengujian mulai 2026-07-16. Target latihan tidak melintasi batas periode berikutnya. Pemilihan konfigurasi dan baseline menggunakan MAE validasi saja. Evaluasi hanya pada tanggal target yang memiliki observasi aktual.

Jumlah pasangan origin-horizon holdout: **9,870**. Pilihan 147 kombinasi seri/horizon: `last_price` = 102, `xgb_medium` = 8, `xgb_shallow` = 37. MA7 tetap dievaluasi meskipun tidak terpilih dalam run ini.

## MAPE holdout per varian

| Varian | Unit | N | Terpilih (%) | XGBoost (%) | Harga terakhir (%) | MA7 (%) |
|---|---|---:|---:|---:|---:|---:|
| Bawang Merah Ukuran Sedang | kg | 470 | 1.443 | 1.406 | 1.421 | 2.397 |
| Bawang Putih Ukuran Sedang | kg | 470 | 1.032 | 1.029 | 1.029 | 1.536 |
| Beras Kualitas Bawah I | kg | 470 | 0.285 | 0.414 | 0.285 | 0.440 |
| Beras Kualitas Bawah II | kg | 470 | 0.302 | 0.496 | 0.302 | 0.458 |
| Beras Kualitas Medium I | kg | 470 | 0.134 | 0.176 | 0.134 | 0.189 |
| Beras Kualitas Medium II | kg | 470 | 0.167 | 0.194 | 0.167 | 0.213 |
| Beras Kualitas Super I | kg | 470 | 0.110 | 0.130 | 0.110 | 0.148 |
| Beras Kualitas Super II | kg | 470 | 0.087 | 0.116 | 0.087 | 0.130 |
| Cabai Merah Besar | kg | 470 | 5.939 | 5.961 | 6.288 | 10.038 |
| Cabai Merah Keriting | kg | 470 | 4.826 | 4.699 | 5.218 | 8.121 |
| Cabai Rawit Hijau | kg | 470 | 2.593 | 3.356 | 2.585 | 3.628 |
| Cabai Rawit Merah | kg | 470 | 5.445 | 7.187 | 5.502 | 7.559 |
| Daging Ayam Ras Segar | kg | 470 | 2.026 | 2.024 | 2.003 | 3.012 |
| Daging Sapi Kualitas 1 | kg | 470 | 0.241 | 0.248 | 0.207 | 0.323 |
| Daging Sapi Kualitas 2 | kg | 470 | 0.232 | 0.252 | 0.212 | 0.335 |
| Gula Pasir Kualitas Premium | kg | 470 | 0.123 | 0.135 | 0.123 | 0.179 |
| Gula Pasir Lokal | kg | 470 | 0.208 | 0.229 | 0.219 | 0.378 |
| Minyak Goreng Curah | liter | 470 | 0.259 | 0.287 | 0.216 | 0.380 |
| Minyak Goreng Kemasan Bermerk 1 | liter | 470 | 0.109 | 0.118 | 0.099 | 0.116 |
| Minyak Goreng Kemasan Bermerk 2 | liter | 470 | 0.096 | 0.111 | 0.091 | 0.119 |
| Telur Ayam Ras Segar | kg | 470 | 1.205 | 1.207 | 1.188 | 1.703 |

## MAE dan RMSE dipisahkan menurut unit

Angka berikut dihitung ulang dari seluruh pasangan uji pada unit yang sama. Harga Rp/kg dan Rp/liter tidak digabung dalam satu MAE/RMSE. N adalah pasangan origin-horizon, bukan jumlah responden atau observasi unik.

| Unit | Metode | N | MAE (Rp/unit) | RMSE (Rp/unit) | MAPE (%) |
|---|---|---:|---:|---:|---:|
| kg | selected | 8460 | 599.71 | 1447.45 | 1.467 |
| kg | xgboost | 8460 | 672.00 | 1721.99 | 1.625 |
| kg | persistence | 8460 | 611.22 | 1491.94 | 1.504 |
| kg | moving_average | 8460 | 913.84 | 2046.56 | 2.266 |
| liter | selected | 1410 | 33.86 | 65.43 | 0.155 |
| liter | xgboost | 1410 | 37.67 | 65.94 | 0.172 |
| liter | persistence | 1410 | 29.68 | 64.84 | 0.135 |
| liter | moving_average | 1410 | 44.75 | 77.05 | 0.205 |

## Interpretasi dan audit

Strategi terpilih tidak dijamin mengungguli baseline pada setiap seri di holdout. XGBoost juga tidak selalu lebih baik daripada harga terakhir. Angka MAPE adalah galat, bukan “akurasi 100 − MAPE”, jaminan profit, atau hasil user testing.

Audit: nol duplikat/nonpositif; 1332 flag IQR statistik tetap dipertahankan. Flag lintas tahun dapat mencerminkan pergerakan harga yang valid, sehingga tidak otomatis dibuang. Missing calendar days termasuk akhir pekan; tidak dibuat menjadi target tercatat. Pengisian fitur input kausal dibatasi empat hari.

Beras Kualitas Bawah II memiliki 1.018 observasi; varian lain 1.020. Unit minyak mengikuti metodologi PIHPS (liter), dengan perbedaan label metadata beranda dicatat dalam audit sumber privat.

Kesiapan teknis: inference replay tujuh horizon dihasilkan dari model tersimpan; validasi lebih lanjut dan pemantauan performa live tetap diperlukan setelah deployment. Persetujuan scope 21 varian oleh tim dan smoke test hosting belum dilakukan.

Sumber: [PIHPS](https://www.bi.go.id/hargapangan/Home), [metodologi/satuan PIHPS](https://www.bi.go.id/Hargapangan/Informasi/FAQ).
