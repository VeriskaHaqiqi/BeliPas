<?php

namespace Tests\Unit\Services;

use App\Services\RecommendationService;
use Tests\TestCase;

class RecommendationServiceTest extends TestCase
{
    public function test_returns_buy_now_when_average_forecast_meets_positive_threshold(): void
    {
        $service = new RecommendationService();

        // Exact +5.0% boundary: AVG = 52,500 vs current = 50,000
        $result = $service->evaluate(50000, array_fill(0, 7, 52500), 5.0);

        $this->assertTrue($result['available']);
        $this->assertSame('BUY NOW', $result['signal']);
        $this->assertSame('buy_now', $result['signal_code']);
        $this->assertSame(52500.0, $result['average_forecast']);
        $this->assertSame(5.0, $result['expected_change_percent']);
    }

    public function test_returns_wait_when_average_forecast_meets_negative_threshold(): void
    {
        $service = new RecommendationService();

        // Exact -5.0% boundary: AVG = 47,500 vs current = 50,000
        $result = $service->evaluate(50000, array_fill(0, 7, 47500), 5.0);

        $this->assertTrue($result['available']);
        $this->assertSame('WAIT', $result['signal']);
        $this->assertSame('wait', $result['signal_code']);
        $this->assertSame(-5.0, $result['expected_change_percent']);
    }

    public function test_returns_monitor_when_expected_change_is_within_threshold(): void
    {
        $service = new RecommendationService();

        $result = $service->evaluate(50000, array_fill(0, 7, 51000), 5.0);

        $this->assertTrue($result['available']);
        $this->assertSame('MONITOR', $result['signal']);
        $this->assertSame('monitor', $result['signal_code']);
        $this->assertSame(2.0, $result['expected_change_percent']);
    }

    public function test_handles_invalid_price_or_incomplete_horizons_gracefully(): void
    {
        $service = new RecommendationService();

        $zeroPrice = $service->evaluate(0, array_fill(0, 7, 50000), 5.0);
        $this->assertFalse($zeroPrice['available']);
        $this->assertNull($zeroPrice['signal']);

        $incomplete = $service->evaluate(50000, [51000, 52000, 53000], 5.0);
        $this->assertFalse($incomplete['available']);
        $this->assertNull($incomplete['signal']);

        $invalidForecast = $service->evaluate(50000, [51000, 51000, 51000, 0, 51000, 51000, 51000], 5.0);
        $this->assertFalse($invalidForecast['available']);
        $this->assertNull($invalidForecast['signal']);
    }
}
