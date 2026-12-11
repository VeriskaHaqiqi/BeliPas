"""Use saved models and selected baselines; no retraining or database writes."""
import argparse, datetime as dt, json, math, re
from pathlib import Path

import pandas as pd
import xgboost as xgb
from train import HORIZONS, VERSION, dump, features, load_data, predict

def infer(d, models, commodity, market, asof, historical=False, model_version=None):
    if any(not re.fullmatch(r"[A-Za-z0-9_-]{1,50}", code) for code in (commodity, market)):
        raise ValueError("Invalid series code.")
    today=dt.datetime.now(dt.timezone(dt.timedelta(hours=7))).date()
    if asof>today: raise ValueError("Tanggal evaluasi tidak boleh di masa depan.")
    if asof<today and not historical:
        raise ValueError("Replay masa lalu butuh --historical-demo.")
    g=d[(d.commodity_code==commodity)&(d.market_code==market)&(d.date<=pd.Timestamp(asof))]
    if len(g)<45: raise ValueError("Butuh minimal 45 observasi input untuk seri ini.")
    folder=Path(models)/f"{commodity}__{market}"
    m=json.loads((folder/"metadata.json").read_text())
    version=m.get("model_version") or model_version
    if not version:
        raise ValueError("Model version is required in metadata or the verified release.")
    if model_version and version != model_version:
        raise ValueError("Model metadata version differs from release.")
    if len(g.unit.unique())!=1 or g.unit.iloc[0]!=m["unit"] or len(g.source_name.unique())!=1 or g.source_name.iloc[0]!=m["source_name"]:
        raise ValueError("Sumber/satuan input tidak cocok dengan model.")
    origin=g.date.max()
    if m["kind"]!="observed" or (not historical and origin.date()!=today):
        raise ValueError("Live inference requires a recorded price for today and an observed model.")
    if origin<pd.Timestamp(m["test_start"]):
        raise ValueError("Acuan sebelum periode test; model belum sah untuk replay tanggal ini.")
    obs=g.set_index("date").price.asfreq("D")
    item=[]
    for h in HORIZONS:
        f,_,ma=features(obs,h); row=f.loc[[origin]]
        strategy=m["selection"][str(h)]["strategy"]
        if strategy=="last_price": value=float(obs.loc[origin])
        elif strategy=="ma7": value=float(ma.loc[origin]) if pd.notna(ma.loc[origin]) else float(obs.loc[origin])
        elif strategy in ("xgb_shallow", "xgb_medium"):
            model=xgb.XGBRegressor(); model.load_model(folder/f"h{h}.json")
            value=float(predict(model,row)[0])
        else: raise ValueError(f"Unknown strategy: {strategy}")
        value=round(value,2)
        if not math.isfinite(value) or value<=0: raise ValueError(f"Prediksi H{h} tidak valid.")
        item.append({"horizon":h,"forecast_date":str(origin.date()+dt.timedelta(days=h)),"predicted_price":value})
    key=f"{commodity}__{market}-{origin.date()}-{version}"
    if historical: key+="-historical-replay"
    return {"run_key":key,"commodity_code":commodity,"market_code":market,
             "source_last_date":str(origin.date()),"current_price":float(obs.loc[origin]),
             "unit":m["unit"],"source_name":m["source_name"],
             "model_version":version,"generated_at":dt.datetime.now(dt.timezone.utc).isoformat(timespec="seconds"),
             "is_mock":bool(historical),"is_historical_replay":bool(historical),"predictions":item}

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--data",type=Path,required=True)
    p.add_argument("--models",type=Path,required=True)
    p.add_argument("--commodity",required=True)
    p.add_argument("--market",required=True)
    p.add_argument("--output",type=Path,required=True)
    p.add_argument("--as-of",type=dt.date.fromisoformat)
    p.add_argument("--historical-demo",action="store_true")
    args=p.parse_args()
    asof=args.as_of or dt.datetime.now(dt.timezone(dt.timedelta(hours=7))).date()
    payload=infer(load_data(args.data),args.models,args.commodity,args.market,asof,args.historical_demo)
    args.output.parent.mkdir(parents=True,exist_ok=True);dump(args.output,payload)
    print(args.output)

if __name__=="__main__": main()
