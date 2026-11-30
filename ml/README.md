# BeliPas | Kode model harga

Folder ini berisi kode Python model BeliPas v2, terpisah dari Laravel. Tidak mengubah skema Supabase, tidak menerbitkan hasil, dan tidak menghubungi database.

- `train.py`: melatih XGBoost H+1 sampai H+7 dan membandingkannya dengan patokan harga terakhir/rerata.
- `forecast.py`: memakai model yang sudah disimpan dan menghasilkan JSON untuk pengujian integrasi Laravel.
- `requirements.txt`: dependensi untuk Python 3.12.

## Jalankan lokal dari folder ml/

```powershell
py -3.12 -m pip install -r requirements.txt
py -3.12 train.py --data data/observed_v2.csv --output outputs/evaluasi_v2 --kind observed --cuts 2026-02-01 2026-05-11 2026-07-16
py -3.12 forecast.py --data data/observed_v2.csv --models outputs/evaluasi_v2/models --commodity BAWANG_MERAH_UKURAN_SEDANG --market JATIM_TRADISIONAL --historical-demo --as-of 2026-11-27 --output outputs/evaluasi_v2/demo_laravel.json
```

CSV yang dipakai untuk uji v2 tersedia di paket privat tim dan **tidak termasuk** di repo ini. Input berkolom `date,commodity_code,market_code,price,unit,source_name`; tanggal ISO dan harga harus positif. Sumber harga: [PIHPS Bank Indonesia](https://www.bi.go.id/hargapangan/Home). Jangan unggah data mentah tanpa ketentuan yang jelas. Folder `data/` dan `outputs/` tidak ikut Git. Gunakan folder output baru untuk latihan ulang. JSON contoh historis ditandai sebagai demo, bukan prakiraan live.
