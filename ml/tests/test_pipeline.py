import datetime as dt
import hashlib
import json
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch

import numpy as np
import pandas as pd

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from train import features, slices, load_data
from forecast import infer
from batch import publish, verify_release


class PipelineTests(unittest.TestCase):
    def test_targets_are_never_filled_and_future_changes_cannot_change_past_features(self):
        observed = pd.Series(np.arange(250)+100., index=pd.date_range('2025-01-01', periods=250))
        observed.iloc[60:62] = np.nan
        first, targets, _ = features(observed, 2)
        self.assertTrue(np.isnan(targets.iloc[58]))
        self.assertTrue(np.isnan(first.current.iloc[60]))
        observed.iloc[100:] *= 10
        second, _, _ = features(observed, 2)
        pd.testing.assert_frame_equal(first.iloc[:100], second.iloc[:100])

    def test_splits_respect_target_dates_at_every_boundary(self):
        dates = pd.date_range('2025-01-01', periods=500)
        frame, targets, _ = features(pd.Series(50000., index=dates), 7)
        blocks = slices(frame, targets, dates[[260, 340, 420]], 7)
        for left, right in zip(blocks, blocks[1:]):
            self.assertLess(left.max()+pd.Timedelta(days=7), right.min())

    def test_duplicate_observations_fail_before_training(self):
        with tempfile.TemporaryDirectory() as folder:
            path = Path(folder)/'input.csv'
            path.write_text('date,commodity_code,market_code,price,unit,source_name\n2026-01-01,EGG,JATIM,23450,kg,PIHPS\n2026-01-01,EGG,JATIM,23450,kg,PIHPS\n')
            with self.assertRaisesRegex(ValueError, 'Duplikat'):
                load_data(path)

    def test_inference_reuses_features_and_rejects_live_stale_or_wrong_units(self):
        with tempfile.TemporaryDirectory() as folder:
            models = Path(folder)
            series = models/'EGG__JATIM'
            series.mkdir()
            meta = {'kind':'observed','unit':'kg','source_name':'PIHPS','test_start':'2026-08-01',
                    'model_version':'test-model','selection':{str(h):{'strategy':'ma7'} for h in range(1,8)}}
            (series/'metadata.json').write_text(json.dumps(meta))
            dates = pd.date_range('2026-06-01','2026-08-31')
            data = pd.DataFrame({'date':dates,'commodity_code':'EGG','market_code':'JATIM','price':np.arange(len(dates))+100.,'unit':'kg','source_name':'PIHPS'})
            with patch('forecast.features', wraps=features) as feature_spy:
                payload = infer(data,models,'EGG','JATIM',dt.date(2026,8,31),True)
                self.assertEqual(feature_spy.call_count,7)
            self.assertTrue(payload['is_historical_replay'])
            self.assertEqual(len(payload['predictions']),7)
            for horizon, row in enumerate(payload['predictions'],1):
                self.assertEqual(row['forecast_date'],str(dt.date(2026,8,31)+dt.timedelta(days=horizon)))
                self.assertEqual(row['predicted_price'],round(float(data.price.tail(7).mean()),2))
            with self.assertRaises(ValueError):
                infer(data,models,'EGG','JATIM',dt.datetime.now(dt.timezone(dt.timedelta(hours=7))).date(),False)
            with self.assertRaises(ValueError):
                infer(data.assign(unit='liter'),models,'EGG','JATIM',dt.date(2026,8,31),True)
            with self.assertRaises(ValueError):
                infer(data,models,'../EGG','JATIM',dt.date(2026,8,31),True)

    def test_corrupt_model_hash_and_path_escape_are_rejected(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            model = root/'h1.json'
            model.write_text('original')
            release = {'schema':'belipas.model-release.v1','series':[{'commodity_code':'EGG','market_code':'JATIM'}],
                       'files':{'h1.json':hashlib.sha256(model.read_bytes()).hexdigest()}}
            (root/'release.json').write_text(json.dumps(release))
            verify_release(root)
            model.write_text('changed')
            with self.assertRaisesRegex(ValueError,'checksum'):
                verify_release(root)
            release['files'] = {'../outside.json':'a'*64}
            (root/'release.json').write_text(json.dumps(release))
            with self.assertRaises(ValueError):
                verify_release(root)

    def test_failed_inference_does_not_replace_a_published_bundle(self):
        with tempfile.TemporaryDirectory() as folder:
            output = Path(folder)/'current.json'
            output.write_text('previous valid bundle')
            release = {'series':[{'commodity_code':'EGG','market_code':'JATIM'}]}
            with patch('batch.verify_release',return_value=(release,'a'*64)), patch('batch.load_data',return_value=None), patch('batch.infer',side_effect=ValueError('bad model')):
                with self.assertRaises(ValueError):
                    publish(Path(folder)/'observed.csv',Path(folder),output,dt.date(2026,8,31),True)
            self.assertEqual(output.read_text(),'previous valid bundle')

    def test_release_rejects_different_inference_code(self):
        with tempfile.TemporaryDirectory() as folder:
            root=Path(folder)
            code=Path(__file__).resolve().parents[1]/'train.py'
            release={'schema':'belipas.model-release.v1','series':[{'commodity_code':'EGG','market_code':'JATIM'}],
                     'files':{},'code_sha256':{'train.py':hashlib.sha256(code.read_text(encoding='utf-8').encode('utf-8')).hexdigest()}}
            (root/'release.json').write_text(json.dumps(release))
            verify_release(root)
            release['code_sha256']['train.py']='0'*64
            (root/'release.json').write_text(json.dumps(release))
            with self.assertRaisesRegex(ValueError,'Inference code'):
                verify_release(root)


if __name__ == '__main__':
    unittest.main()
