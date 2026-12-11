"""Package an existing v2 run after reproducing its saved holdout predictions.

No training, source-file edits, database writes, or copying of the input CSV.
Output must be a new private directory.
"""
import argparse
import ast
import hashlib
import json
import shutil
import tempfile
from pathlib import Path

import numpy as np
import pandas as pd
import xgboost as xgb

from build_release import build
from train import dump, features, load_data, predict


def verify_features(legacy_code):
    old = ast.parse(legacy_code.read_text(encoding='utf-8'))
    current = ast.parse((Path(__file__).parent/'train.py').read_text(encoding='utf-8'))
    for name in ['features', 'predict', 'load_data', 'err']:
        nodes = [next(n for n in tree.body if isinstance(n, ast.FunctionDef) and n.name == name)
                 for tree in [old, current]]
        if ast.dump(nodes[0]) != ast.dump(nodes[1]):
            raise ValueError(f'Legacy calculation differs: {name}')
    for name in ['LAGS', 'WINDOWS', 'HORIZONS']:
        nodes = [next(n.value for n in tree.body if isinstance(n, ast.Assign)
                      and any(isinstance(t, ast.Name) and t.id == name for t in n.targets))
                 for tree in [old, current]]
        if ast.dump(nodes[0]) != ast.dump(nodes[1]):
            raise ValueError(f'Legacy feature configuration differs: {name}')


def verify_holdout(data, training, summary):
    points = pd.read_csv(training/'test_predictions.csv')
    if points.empty or points.duplicated(['commodity_code', 'market_code', 'origin_date', 'horizon']).any():
        raise ValueError('Empty or duplicate holdout predictions.')
    if set(zip(points.commodity_code, points.market_code)) != {tuple(key.split('__')) for key in summary['series']}:
        raise ValueError('Holdout series differ from training metadata.')
    maximum = 0.0
    for key, metadata in summary['series'].items():
        commodity, market = key.split('__')
        folder = training/'models'/key
        if json.loads((folder/'metadata.json').read_text()) != metadata:
            raise ValueError(f'Metadata differs from training summary: {key}')
        group = data[(data.commodity_code == commodity) & (data.market_code == market)]
        if len(group) != metadata['observations'] or group.unit.nunique() != 1 or group.source_name.nunique() != 1:
            raise ValueError(f'Input observations differ from training: {key}')
        observed = group.set_index('date').price.asfreq('D')
        for h in range(1, 8):
            subset = points[(points.commodity_code == commodity) & (points.market_code == market) & (points.horizon == h)]
            if subset.empty:
                raise ValueError(f'Missing holdout horizon: {key} H{h}')
            origins = pd.DatetimeIndex(pd.to_datetime(subset.origin_date))
            targets = pd.DatetimeIndex(pd.to_datetime(subset.target_date))
            if not (targets == origins + pd.Timedelta(days=h)).all():
                raise ValueError(f'Holdout dates differ from horizons: {key} H{h}')
            if not np.allclose(observed.loc[targets].to_numpy(), subset.actual.to_numpy(), rtol=0, atol=.005):
                raise ValueError(f'Holdout labels differ from observed prices: {key} H{h}')
            frame, _, average = features(observed, h)
            frame = frame.loc[origins]
            model = xgb.XGBRegressor()
            model.load_model(folder/f'h{h}.json')
            estimates = {'xgboost': predict(model, frame), 'persistence': frame.current.to_numpy(),
                         'moving_average': average.loc[origins].fillna(frame.current).to_numpy()}
            strategy = metadata['selection'][str(h)]['strategy']
            estimates['selected'] = estimates[{'last_price': 'persistence', 'ma7': 'moving_average',
                                                'xgb_shallow': 'xgboost', 'xgb_medium': 'xgboost'}[strategy]]
            for method, values in estimates.items():
                difference = np.abs(values - subset[method].to_numpy())
                if not np.isfinite(values).all() or not np.allclose(values, subset[method], rtol=1e-6, atol=.02):
                    raise ValueError(f'Saved predictions do not reproduce: {key} H{h} {method}')
                maximum = max(maximum, float(difference.max()))
    return {'holdout_rows': len(points), 'methods_checked': ['selected', 'xgboost', 'persistence', 'moving_average'],
            'maximum_absolute_difference': maximum, 'runtime_xgboost': xgb.__version__,
            'training_xgboost': summary['xgboost_version'], 'retrained': False}


def package(data_path, training, legacy_code, output, scope):
    if output.exists():
        raise ValueError('Output already exists; choose a new private directory.')
    summary = json.loads((training/'run_summary.json').read_text())
    if summary.get('model_version') != 'belipas-xgb-v2' or not summary.get('series'):
        raise ValueError('Expected an existing belipas-xgb-v2 run.')
    if hashlib.sha256(data_path.read_bytes()).hexdigest() != summary['input_sha256']:
        raise ValueError('Input checksum differs from the original training run.')
    verify_features(legacy_code)
    data = load_data(data_path)
    report = verify_holdout(data, training, summary)
    output.parent.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(prefix='package-v2-', dir=output.parent) as temporary:
        stage = Path(temporary)/'release'
        stage.mkdir()
        for name in ['run_summary.json', 'test_predictions.csv']:
            shutil.copy2(training/name, stage/name)
        for key in summary['series']:
            destination = stage/'models'/key
            destination.mkdir(parents=True)
            for name in ['metadata.json', *[f'h{h}.json' for h in range(1, 8)]]:
                source = training/'models'/key/name
                shutil.copy2(source, destination/name)
                if hashlib.sha256(source.read_bytes()).digest() != hashlib.sha256((destination/name).read_bytes()).digest():
                    raise ValueError('Copied artifact checksum differs.')
        release = build(stage, scope)
        release['compatibility'] = report
        release['legacy_training_code_sha256'] = hashlib.sha256(legacy_code.read_bytes()).hexdigest()
        dump(stage/'release.json', release)
        dump(stage/'compatibility_report.json', report)
        stage.rename(output)
    return {'model_version': summary['model_version'], 'series': len(summary['series']), **report}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--data', type=Path, required=True)
    parser.add_argument('--training', type=Path, required=True)
    parser.add_argument('--legacy-code', type=Path, required=True)
    parser.add_argument('--output', type=Path, required=True)
    parser.add_argument('--scope-type', choices=['province', 'market'], required=True)
    args = parser.parse_args()
    print(json.dumps(package(args.data, args.training, args.legacy_code, args.output, args.scope_type), indent=2))
