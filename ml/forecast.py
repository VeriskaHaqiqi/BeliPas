"""Use saved models and selected baselines; no retraining or database writes."""
import argparse, datetime as dt, json, math
from pathlib import Path

import pandas as pd
import xgboost as xgb
from train import HORIZONS, VERSION, dump, features, load_data, predict

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--data",type=Path,required=True)
    p.add_argument("--models",type=Path,required=True,help="Folder outputs/<run>/models")
    p.add_argument("--commodity",required=True)
    p.add_argument("--market",required=True)
    p.add_argument("--output",type=Path,required=True)
    p.add_argument("--as-of",type=dt.date.fromisoformat)
    p.add_argument("--historical-demo",action="store_true")
    args=p.parse_args()
    today=dt.datetime.now(dt.timezone(dt.timedelta(hours=7))).date()
    asof=args.as_of or today
    if asof>today: raise SystemExit("Tanggal evaluasi tidak boleh di masa depan.")
    if asof<today and not args.historical_demo:
        raise SystemExit("Replay masa lalu butuh --historical-demo.")
    d=load_data(args.data)
    g=d[(d.commodity_code==args.commodity)&(d.market_code==args.market)&(d.date<=pd.Timestamp(asof))]
    if len(g)<45: raise SystemExit("Butuh minimal 45 observasi input untuk seri ini.")
    folder=args.models/f"{args.commodity}__{args.market}"
    m=json.loads((folder/"metadata.json").read_text())
    if len(g.unit.unique())!=1 or g.unit.iloc[0]!=m["unit"] or len(g.source_name.unique())!=1 or g.source_name.iloc[0]!=m["source_name"]:
        raise SystemExit("Sumber/satuan input tidak cocok dengan model.")
    origin=g.date.max(); age=(asof-origin.date()).days
    if not args.historical_demo and (age>4 or m["kind"]!="observed"):
        raise SystemExit("Data acuan terlalu lama atau model memakai data demo; hasil tidak diterbitkan.")
    if origin<pd.Timestamp(m["test_start"]):
        raise SystemExit("Acuan sebelum periode test; model belum sah untuk replay tanggal ini.")
    obs=g.set_index("date").price.asfreq("D")
    item=[]
    for h in HORIZONS:
        f,_,ma=features(obs,h); row=f.loc[[origin]]
        strategy=m["selection"][str(h)]["strategy"]
        if strategy=="last_price": value=float(obs.loc[origin])
        elif strategy=="ma7": value=float(ma.loc[origin]) if pd.notna(ma.loc[origin]) else float(obs.loc[origin])
        else:
            model=xgb.XGBRegressor(); model.load_model(folder/f"h{h}.json")
            value=float(predict(model,row)[0])
        value=round(value,2)
        if not math.isfinite(value) or value<=0: raise SystemExit(f"Prediksi H{h} tidak valid.")
        item.append({"horizon":h,"forecast_date":str(origin.date()+dt.timedelta(days=h)),"predicted_price":value})
    key=f"{args.commodity}__{args.market}-{origin.date()}-{VERSION}"
    if args.historical_demo: key+="-historical-replay"
    payload={"run_key":key,"commodity_code":args.commodity,"market_code":args.market,
             "source_last_date":str(origin.date()),"current_price":float(obs.loc[origin]),
             "model_version":VERSION,"generated_at":dt.datetime.now(dt.timezone.utc).isoformat(timespec="seconds"),
             "is_mock":bool(args.historical_demo), "predictions":item}
    args.output.parent.mkdir(parents=True,exist_ok=True);dump(args.output,payload)
    print(args.output)

if __name__=="__main__": main()
