"""Atomically publish a complete forecast bundle; failures preserve the previous file."""
import argparse
import datetime as dt
import hashlib
import json
import os
import tempfile
from pathlib import Path

from forecast import infer
from train import load_data


def verify_release(root):
    path = root/'release.json'
    release = json.loads(path.read_text())
    if release.get('schema') != 'belipas.model-release.v1' or not release.get('series'):
        raise ValueError('Invalid model release.')
    for name, expected in release.get('code_sha256', {}).items():
        if Path(name).name != name or hashlib.sha256((Path(__file__).parent/name).read_text(encoding='utf-8').encode('utf-8')).hexdigest() != expected:
            raise ValueError(f'Inference code differs from release: {name}')
    for relative, expected in release['files'].items():
        candidate = (root/relative).resolve()
        if not candidate.is_relative_to(root.resolve()) or hashlib.sha256(candidate.read_bytes()).hexdigest() != expected:
            raise ValueError(f'Model checksum mismatch: {relative}')
    keys = [(s['commodity_code'], s['market_code']) for s in release['series']]
    if len(keys) != len(set(keys)):
        raise ValueError('Duplicate model series.')
    return release, hashlib.sha256(path.read_bytes()).hexdigest()


def publish(data_path, training, output, asof, historical):
    release, manifest_hash = verify_release(training)
    data = load_data(data_path)
    forecasts = []
    for item in release['series']:
        payload = infer(data, training/'models', item['commodity_code'], item['market_code'], asof, historical,
                        model_version=release.get('model_version'))
        if payload['model_version'] != release['model_version'] or payload['unit'] != item['unit'] or payload['source_name'] != item['source_name']:
            raise ValueError('Release/inference metadata mismatch.')
        forecasts.append({**payload, 'market_scope_type': item['market_scope_type'], 'evaluation': item['evaluation']})
    bundle = {'schema': 'belipas.forecast-bundle.v1', 'model_version': release['model_version'],
              'mode': 'historical_replay' if historical else 'live',
              'generated_at': dt.datetime.now(dt.timezone.utc).isoformat(timespec='seconds'),
              'source_sha256': hashlib.sha256(data_path.read_bytes()).hexdigest(),
              'release_sha256': manifest_hash, 'series': forecasts}
    output.parent.mkdir(parents=True, exist_ok=True)
    fd, temporary = tempfile.mkstemp(prefix=output.name+'.', suffix='.tmp', dir=output.parent)
    try:
        with os.fdopen(fd, 'w', encoding='utf-8') as handle:
            json.dump(bundle, handle, indent=2, allow_nan=False)
            handle.write('\n')
            handle.flush()
            os.fsync(handle.fileno())
        os.replace(temporary, output)
    finally:
        if os.path.exists(temporary):
            os.unlink(temporary)
    return bundle


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--data', type=Path, required=True)
    parser.add_argument('--training', type=Path, required=True)
    parser.add_argument('--output', type=Path, required=True)
    parser.add_argument('--as-of', type=dt.date.fromisoformat)
    parser.add_argument('--historical-demo', action='store_true')
    args = parser.parse_args()
    today = dt.datetime.now(dt.timezone(dt.timedelta(hours=7))).date()
    bundle = publish(args.data, args.training, args.output, args.as_of or today, args.historical_demo)
    print(f"Published {len(bundle['series'])} series ({bundle['mode']}): {args.output}")
