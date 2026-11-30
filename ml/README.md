# BeliPas | Training dan inference batch

Folder ini berisi training dan inference `belipas-xgb-v3`. Python tidak menghubungi database atau mengubah harga tercatat. Laravel menyediakan perintah `ml:refresh` untuk ekspor harga dan pembuatan bundle secara atomik.

- `train.py`: melatih XGBoost H+1 sampai H+7 dan membandingkannya dengan patokan harga terakhir/rerata.
- `forecast.py`: memakai model yang sudah disimpan dan menghasilkan JSON untuk pengujian integrasi Laravel.
- `batch.py`: validasi checksum release dan publikasi bundle lengkap.
- `build_release.py`: manifest artifact dan evaluasi holdout tiap seri.
- `audit_data.py`: audit missing, duplikasi, dan flag outlier tanpa mengubah harga.
- `requirements.txt`: dependensi dipin; diverifikasi pada Python 3.11.

## Jalankan lokal dari folder ml/

```powershell
py -3.11 -m pip install -r requirements.txt
py -3.11 audit_data.py --data data/observed21.csv --output outputs/audit21.json
py -3.11 train.py --data data/observed21.csv --output outputs/v3 --kind observed --cuts 2026-02-01 2026-05-11 2026-07-16
py -3.11 build_release.py --training outputs/v3 --scope-type province
py -3.11 batch.py --data data/observed21.csv --training outputs/v3 --output outputs/current.json --as-of 2026-11-27 --historical-demo
py -3.11 -m unittest discover -s tests -v
```

CSV yang dipakai untuk uji v2 tersedia di paket privat tim dan **tidak termasuk** di repo ini. Input berkolom `date,commodity_code,market_code,price,unit,source_name`; tanggal ISO dan harga harus positif. Sumber harga: [PIHPS Bank Indonesia](https://www.bi.go.id/hargapangan/Home). Jangan unggah data mentah tanpa ketentuan yang jelas. Folder `data/` dan `outputs/` tidak ikut Git. Gunakan folder output baru untuk latihan ulang. JSON contoh historis ditandai sebagai demo, bukan prakiraan live.

Release v3 menggunakan 21 varian dengan 21.418 observasi. Gunakan `liter` untuk minyak dan `kg` untuk varian lainnya sesuai profil sumber yang diaudit. Baseline harga terakhir/MA7 dibandingkan dengan XGBoost dan strategi dipilih pada validasi; model XGBoost tidak dipaksakan jika baseline lebih baik.

Lihat [serah terima Tya](../docs/ML_HANDOFF.md), [evaluasi](../docs/ML_EVALUATION.md), dan [operasional deployment](../docs/ML_DEPLOYMENT.md). Supaya Laravel membaca bundle, gunakan mode `batch` secara eksplisit. Replay historis hanya diizinkan pada local/testing; default aplikasi tetap tanpa forecast jika belum dikonfigurasi.
