"""Package immutable model hashes and held-out metrics; raw prices stay private."""
import argparse
import datetime as dt
import hashlib
import json
from pathlib import Path

import pandas as pd
from train import dump, err


def build(training, scope):
    summary = json.loads((training/'run_summary.json').read_text())
    points = pd.read_csv(training/'test_predictions.csv')
    files, series = {}, []
    for key, meta in summary['series'].items():
        for name in ['metadata.json', *[f'h{h}.json' for h in range(1, 8)]]:
            relative = f'models/{key}/{name}'
            files[relative] = hashlib.sha256((training/relative).read_bytes()).hexdigest()
        commodity, market = key.split('__')
        subset = points[(points.commodity_code == commodity) & (points.market_code == market)]
        methods = {method: {**err(subset.actual, subset[column]), 'samples': len(subset)} for method, column in
                   [('selected', 'selected'), ('xgboost', 'xgboost'), ('persistence', 'persistence'), ('moving_average', 'moving_average')]}
        series.append({'commodity_code': commodity, 'market_code': market, 'market_scope_type': scope,
                       'unit': meta['unit'], 'source_name': meta['source_name'],
                       'evaluation': {'methods': methods, 'test_start': meta['test_start'],
                                      'test_end': str(pd.to_datetime(subset.target_date).max().date()),
                                      'selection_basis': 'validation MAE only; no selection on test',
                                      'samples': len(subset)}})
    result = {'schema': 'belipas.model-release.v1', 'model_version': summary['model_version'],
              'created_at': dt.datetime.now(dt.timezone.utc).isoformat(timespec='seconds'),
              'input_sha256': summary['input_sha256'], 'xgboost_version': summary['xgboost_version'],
              'code_sha256': {name: hashlib.sha256((Path(__file__).parent/name).read_text(encoding='utf-8').encode('utf-8')).hexdigest()
                              for name in ['train.py', 'forecast.py', 'batch.py', 'requirements.txt']},
              'series': series, 'files': files}
    dump(training/'release.json', result)
    return result


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--training', type=Path, required=True)
    parser.add_argument('--scope-type', choices=['province', 'market'], required=True)
    args = parser.parse_args()
    result = build(args.training, args.scope_type)
    print(f"Released {len(result['series'])} series, {len(result['files'])} checksummed files.")
