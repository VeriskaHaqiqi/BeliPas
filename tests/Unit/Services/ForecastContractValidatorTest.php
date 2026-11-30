<?php

namespace Tests\Unit\Services;

use App\Services\Ml\ForecastContractValidator;
use App\Services\Ml\MockForecastProvider;
use App\Services\Ml\NullForecastProvider;
use App\Services\RecommendationService;
use InvalidArgumentException;
use Tests\TestCase;

class ForecastContractValidatorTest extends TestCase
{
    public function test_null_forecast_provider_returns_null_when_ml_is_unconfigured(): void
    {
        $provider = new NullForecastProvider();

        $this->assertNull($provider->getForecast('CABAI_RAWIT'));
        $this->assertNull($provider->getEvaluationMetrics('CABAI_RAWIT'));
    }

    public function test_mock_forecast_provider_is_explicitly_labeled_and_validates_contract(): void
    {
        $provider = new MockForecastProvider(new ForecastContractValidator(new RecommendationService()));
        $result = $provider->getForecast('CABAI_RAWIT', 'PASAR_TURI');

        $this->assertNotNull($result);
        $this->assertTrue($result['is_mock']);
        $this->assertCount(7, $result['predictions']);
        $this->assertSame('up', $result['trend']);
        $this->assertSame('BUY NOW', $result['recommendation']['signal']);
    }

    public function test_validator_rejects_incomplete_or_duplicate_horizons(): void
    {
        $validator = new ForecastContractValidator(new RecommendationService());

        $this->expectException(InvalidArgumentException::class);

        $validator->normalize([
            'run_key' => 'invalid-run',
            'commodity_code' => 'CABAI_RAWIT',
            'market_code' => 'PASAR_TURI',
            'source_last_date' => '2026-11-30',
            'current_price' => 50000,
            'model_version' => 'v1.0',
            'generated_at' => '2026-11-30T08:00:00+07:00',
            'predictions' => [
                ['horizon' => 1, 'forecast_date' => '2026-12-01', 'predicted_price' => 51000],
            ],
        ]);
    }

    public function test_validator_rejects_nonfinite_prices_fractional_horizons_and_wrong_dates(): void
    {
        $validator = new ForecastContractValidator(new RecommendationService());
        $valid = (new MockForecastProvider($validator))->getForecast('CABAI_RAWIT', 'PASAR_TURI');
        foreach (['infinite_price', 'fractional_horizon', 'wrong_date'] as $case) {
            $payload = $valid;
            if ($case === 'infinite_price') {
                $payload['predictions'][0]['predicted_price'] = INF;
            } elseif ($case === 'fractional_horizon') {
                $payload['predictions'][0]['horizon'] = 1.5;
            } else {
                $payload['predictions'][0]['forecast_date'] = '2026-12-09';
            }
            try {
                $validator->normalize($payload);
                $this->fail('Invalid payload accepted: '.$case);
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
