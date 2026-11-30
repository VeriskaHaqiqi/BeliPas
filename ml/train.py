"""BeliPas: reproducible, leakage-aware direct 1–7 calendar-day forecasts."""
import argparse, datetime as dt, hashlib, json, math, re
from pathlib import Path

import matplotlib
matplotlib.use("Agg")
import matplotlib.pyplot as plt
import numpy as np
import pandas as pd
import xgboost as xgb

VERSION = "belipas-xgb-v3"
HORIZONS = range(1, 8)
LAGS = (1, 2, 3, 7, 14, 28)
WINDOWS = (3, 7, 14, 28)
CONFIGS = {"xgb_shallow": (2, 220, .035), "xgb_medium": (4, 300, .035)}
CANDIDATES = ("last_price", "ma7", *CONFIGS)

def load_data(path):
    d = pd.read_csv(path, dtype={"commodity_code": str, "market_code": str})
    required = {"date","commodity_code","market_code","price","unit","source_name"}
    if missing := required - set(d):
        raise ValueError(f"Kolom kurang: {sorted(missing)}")
    d["date"] = pd.to_datetime(d.date, format="%Y-%m-%d", errors="raise").dt.normalize()
    d["price"] = pd.to_numeric(d.price, errors="raise")
    if d[list(required)].isna().any().any() or not np.isfinite(d.price).all() or not d.price.gt(0).all():
        raise ValueError("Kolom wajib kosong atau harga tidak valid.")
    if d.duplicated(["date","commodity_code","market_code"]).any():
        raise ValueError("Duplikat tanggal + komoditas + pasar; putuskan revisinya, jangan dirata-rata otomatis.")
    return d.sort_values("date")

def features(observed, h):
    # Isi celah input secara kausal, maksimal 4 hari; label tidak pernah diisi.
    levels = observed.ffill(limit=4)
    f = pd.DataFrame(index=observed.index)
    f["current"] = observed
    for i in LAGS:
        f[f"lag_{i}_relative"] = levels.shift(i).div(levels).sub(1)
    for w in WINDOWS:
        roll = levels.rolling(w, min_periods=max(2, w//2))
        f[f"ma_{w}_relative"] = roll.mean().div(levels).sub(1)
        f[f"vol_{w}_relative"] = roll.std().div(levels)
        f[f"observed_{w}"] = observed.notna().rolling(w).mean()
    future = observed.index + pd.Timedelta(days=h)
    for k,a,n in [("dow",future.dayofweek,7),("year",future.dayofyear,365.25)]:
        f[k+"_sin"] = np.sin(2*np.pi*a/n)
        f[k+"_cos"] = np.cos(2*np.pi*a/n)
    return f, observed.shift(-h), levels.rolling(7,min_periods=3).mean()

def slices(f, y, cuts, h):
    target = f.index + pd.Timedelta(days=h)
    a,b,c = cuts
    valid = f.current.notna() & y.notna()
    masks = [(target<a), (f.index>=a)&(target<b), (f.index>=b)&(target<c), f.index>=c]
    sets = [f.index[valid & mask] for mask in masks]
    if min(map(len, sets)) < 15:
        raise ValueError(f"H{h}: minimal 15 pasangan observasi di setiap blok; cek cakupan kalender.")
    for left,right in zip(sets,sets[1:]):
        assert left.max()+pd.Timedelta(days=h) < right.min()
    return sets

def predict(model, f):
    return f.current.to_numpy() * np.exp(model.predict(f.drop(columns="current")))

def err(a,p):
    a,p=np.asarray(a),np.asarray(p)
    e=np.abs(a-p)
    return {"mae":float(e.mean()), "rmse":float(np.sqrt(np.mean(e**2))), "mape_pct":float((e/a).mean()*100)}

def dump(p,v):
    p.write_text(json.dumps(v,indent=2,ensure_ascii=False,allow_nan=False)+"\n",encoding="utf-8")

def fit_series(g, out, kind, explicit_cuts=None):
    codes = (str(g.commodity_code.iloc[0]),str(g.market_code.iloc[0]))
    if any(not re.fullmatch(r"[A-Za-z0-9_-]{1,50}",x) for x in codes):
        raise ValueError("Kode seri harus alfanumerik, underscore, atau strip; maksimal 50 karakter.")
    if any(g[k].nunique()!=1 for k in ("unit","source_name")):
        raise ValueError(f"{codes}: unit atau sumber bercampur.")
    observed = g.set_index("date").price.asfreq("D")
    if len(g)<180: raise ValueError(f"{codes}: minimal 180 observasi aktual.")
    cuts = explicit_cuts or [observed.index[int(len(observed)*r)] for r in (.60,.75,.85)]
    key = "__".join(codes)
    mm = out/"models"/key
    mm.mkdir(parents=True,exist_ok=True)
    rows, points, forecasts, selection = [],[],[],{}
    now=dt.datetime.now(dt.timezone.utc)
    origin=observed.last_valid_index()
    for h in HORIZONS:
        f,y,ma=features(observed,h)
        t,v,c,s=slices(f,y,cuts,h)
        inds = v.union(c).union(s).union(pd.DatetimeIndex([origin]))
        ss=f.loc[inds]; predictors=f.columns.drop("current").tolist()
        ps={"last_price":ss.current.to_numpy(),"ma7":ma.loc[inds].fillna(ss.current).to_numpy()}
        models={}
        for name,(depth,n,eta) in CONFIGS.items():
            model=xgb.XGBRegressor(max_depth=depth,n_estimators=n,learning_rate=eta, subsample=.85,
                colsample_bytree=.85,min_child_weight=5,reg_lambda=3.,objective="reg:squarederror",
                random_state=42,n_jobs=2,tree_method="hist")
            model.fit(f.loc[t,predictors], np.log(y.loc[t]/f.loc[t,"current"]))
            models[name]=model
            ps[name]=predict(model,ss)
        ps=pd.DataFrame(ps,index=inds)
        val_mae = {name:err(y.loc[v],ps.loc[v,name])["mae"] for name in CANDIDATES}
        xname=min(CONFIGS,key=val_mae.get)
        winner=min(("last_price","ma7",xname),key=val_mae.get)
        models[xname].save_model(mm/f"h{h}.json")
        reload=xgb.XGBRegressor()
        reload.load_model(mm/f"h{h}.json")
        assert np.allclose(predict(reload,ss),ps[xname])
        errors=np.sort(np.abs(y.loc[c].to_numpy()-ps.loc[c,winner].to_numpy()))
        q=float(errors[min(len(errors),math.ceil((len(errors)+1)*.9))-1])
        metainfo={"commodity_code":codes[0],"market_code":codes[1],"horizon":h,
                  "n_train":len(t),"n_validation":len(v),"n_calibration":len(c),"n_test":len(s)}
        for name in ("last_price","ma7",xname,winner):
            role=["persistence","moving_average","xgboost","selected"][len(rows)%4]
            rows.append({**metainfo,"method":role,"variant":name,
                         "validation_mae":val_mae[name], **err(y.loc[s],ps.loc[s,name]),
                         "coverage_90_pct": float(np.mean(np.abs(y.loc[s]-ps.loc[s,name])<=q)*100) if role=="selected" else None})
        for ix in s:
            points.append({"commodity_code":codes[0],"market_code":codes[1],"horizon":h,
                           "origin_date":ix.date(),"target_date":(ix+pd.Timedelta(days=h)).date(),
                           "actual":y.loc[ix],"persistence":ps.loc[ix,"last_price"],"moving_average":ps.loc[ix,"ma7"],
                           "xgboost":ps.loc[ix,xname],"selected":ps.loc[ix,winner]})
        raw=float(ps.loc[origin,winner]); pp=round(raw,2)
        assert math.isfinite(pp) and pp>0
        forecasts.append({"horizon":h,"forecast_date":str((origin+pd.Timedelta(days=h)).date()),"predicted_price":pp})
        selection[str(h)]={"strategy":winner,"xgboost_config":xname,"validation_mae":val_mae,
                           "lower_90_empirical":round(max(0.,raw-q),2),"upper_90_empirical":round(raw+q,2),
                           "calibration_absolute_error_quantile":q,
                           "decision_note":"baseline used if selected on validation; no test-driven selection"}
    payload={"run_key":f"{key}-{origin.date()}-{VERSION}","commodity_code":codes[0],"market_code":codes[1],
             "source_last_date":str(origin.date()),"current_price":float(observed.loc[origin]),
             "generated_at":now.isoformat(timespec="seconds"),"model_version":VERSION,
             "is_mock":True,"predictions":forecasts}
    assert [p["horizon"] for p in forecasts]==list(HORIZONS) and len({p["forecast_date"] for p in forecasts})==7
    meta={"commodity_code":codes[0],"market_code":codes[1],"model_version":VERSION,
          "trained_at":now.isoformat(timespec="seconds"),"xgboost_version":xgb.__version__,
          "kind":kind,"unit":str(g.unit.iloc[0]),"source_name":str(g.source_name.iloc[0]),"observations":len(g),
          "calendar_days":len(observed),"missing_calendar_days":int(observed.isna().sum()),
          "first_observation":str(observed.index.min().date()),"last_observation":str(origin.date()),
          "validation_start":str(cuts[0].date()),"calibration_start":str(cuts[1].date()),"test_start":str(cuts[2].date()),
          "horizon_definition":"calendar days; evaluation targets observed only","selection":selection,
          "features":predictors,
          "integration_status":"historical rehearsal only; do not publish as a current forecast"}
    dump(out/f"forecast_{key}.json",payload)
    dump(mm/"metadata.json",meta)
    return rows,points,meta,payload

def make_chart(metas, rows, p, out):
    key=next(iter(metas)); c,m=key.split("__")
    v=rows[(rows.commodity_code==c)&(rows.market_code==m)]
    series=p[(p.commodity_code==c)&(p.market_code==m)&(p.horizon==1)].tail(55)
    plt.rcParams.update({"font.family":"DejaVu Sans","axes.spines.top":False,"axes.spines.right":False,
                         "axes.labelcolor":"#24354a","text.color":"#152a43","axes.edgecolor":"#9aabbb"})
    fig,ax=plt.subplots(1,2,figsize=(13,5.25),layout="constrained")
    fig.set_facecolor("#f5f8fb")
    for x in ax: x.set_facecolor("#f5f8fb"); x.grid(axis="y",alpha=.24)
    colors={"xgboost":"#087e80","persistence":"#e09336","moving_average":"#6a71b5"}
    for name,label in [("xgboost","XGBoost"),("persistence","Harga terakhir"),("moving_average","Rata-rata 7 hari")]:
        z=v[v.method==name];ax[0].plot(z.horizon,z.mae,label=label,marker="o",lw=2,color=colors[name])
    unit=metas[key]["unit"]
    ax[0].set(title="Galat uji per horizon",xlabel="Hari kalender ke-",ylabel=f"MAE (Rp/{unit})",xticks=list(HORIZONS))
    ax[0].legend(frameon=False)
    dates=pd.to_datetime(series.target_date)
    ax[1].plot(dates,series.actual,lw=2.3,color="#172b45",label="Harga aktual")
    ax[1].plot(dates,series.xgboost,lw=1.5,color=colors["xgboost"],label="XGBoost")
    ticks=dates.iloc[::max(1,len(dates)//5)]; ax[1].set_xticks(ticks)
    ax[1].set_xticklabels(ticks.dt.strftime("%d-%m-%Y"),rotation=25,ha="right")
    ax[1].set(title="Contoh backtest H+1",ylabel=f"Harga (Rp/{unit})")
    ax[1].legend(frameon=False)
    fig.suptitle(f"BeliPas  |  {c.replace('_',' ').title()} · {m.replace('_',' ').title()}\n"+
                 ("SIMULASI · bukan validasi pasar" if metas[key]["kind"]=="synthetic_demo" else "Backtest historis · bukan ramalan hari ini"),
                 fontsize=15,fontweight="bold")
    fig.savefig(out/"grafik_backtest.png",dpi=180)
    plt.close(fig)

def main():
    a=argparse.ArgumentParser(description=__doc__)
    a.add_argument("--data",type=Path,required=True); a.add_argument("--output",type=Path,required=True)
    a.add_argument("--kind",choices=["observed","synthetic_demo"],required=True)
    a.add_argument("--cuts", nargs=3, metavar=("VALIDATION_START","CALIBRATION_START","TEST_START"), help="Fixed chronological dates YYYY-MM-DD")
    args=a.parse_args(); out=args.output; out.mkdir(parents=True,exist_ok=True)
    if (out/"run_summary.json").exists():
        raise SystemExit("Folder output sudah berisi run; gunakan folder baru untuk menjaga jejak hasil.")
    cuts = [pd.Timestamp(dt.date.fromisoformat(x)) for x in args.cuts] if args.cuts else None
    if cuts and not cuts[0]<cuts[1]<cuts[2]: a.error("--cuts harus berurutan")
    d=load_data(args.data)
    all_rows,all_points,metas,skipped=[],[],{},{}
    for (c,m),g in d.groupby(["commodity_code","market_code"]):
        key=f"{c}__{m}"
        try:
            rows,pts,meta,_=fit_series(g,out,args.kind,cuts)
        except ValueError as e:
            skipped[key]=str(e)
            continue
        metas[key]=meta;all_rows+=rows;all_points+=pts
    if not metas: raise ValueError(f"Tidak ada seri bisa dilatih: {skipped}")
    rows=pd.DataFrame(all_rows); p=pd.DataFrame(all_points)
    rows.fillna("").to_csv(out/"metrics_by_horizon.csv",index=False); p.to_csv(out/"test_predictions.csv",index=False)
    make_chart(metas,rows,p,out)
    report={"model_version":VERSION,"kind":args.kind,"input_rows":len(d),"input_sha256":hashlib.sha256(args.data.read_bytes()).hexdigest(),
            "xgboost_version":xgb.__version__, "series":metas, "skipped":skipped}
    dump(out/"run_summary.json",report)
    print(rows.groupby("method")[["mae","rmse","mape_pct"]].mean().round(2).to_string())
    print(f"{len(metas)} trained; {len(skipped)} skipped; output {out}")

if __name__=="__main__": main()
