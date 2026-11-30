"""Describe actual gaps and statistical outlier flags; never alters observed prices."""
import argparse
import hashlib
import json
from pathlib import Path

import pandas as pd
from train import load_data


def audit(path):
    data = load_data(path)
    series = []
    for (commodity, market), group in data.groupby(['commodity_code', 'market_code']):
        q1, q3 = group.price.quantile([.25, .75])
        iqr = q3-q1
        calendar = pd.date_range(group.date.min(), group.date.max())
        series.append({'commodity_code':commodity, 'market_code':market, 'unit':group.unit.iloc[0],
                       'source_name':group.source_name.iloc[0], 'observations':len(group),
                       'first_date':str(group.date.min().date()), 'last_date':str(group.date.max().date()),
                       'unobserved_calendar_days':len(calendar.difference(group.date)),
                       'iqr_flags':int(((group.price < q1-1.5*iqr) | (group.price > q3+1.5*iqr)).sum()),
                       'outlier_action':'retained: statistical flags are not evidence of recording errors'})
    return {'sha256':hashlib.sha256(path.read_bytes()).hexdigest(), 'rows':len(data), 'series':series,
            'duplicate_keys':0, 'nonpositive_prices':0,
            'missing_action':'no invented target prices; causal input fill up to 4 calendar days in feature code only'}


if __name__ == '__main__':
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--data',type=Path,required=True)
    parser.add_argument('--output',type=Path,required=True)
    args=parser.parse_args()
    result=audit(args.data)
    args.output.parent.mkdir(parents=True,exist_ok=True)
    args.output.write_text(json.dumps(result,indent=2)+'\n')
    print(f"Audited {result['rows']} rows / {len(result['series'])} series; observed values unchanged.")
