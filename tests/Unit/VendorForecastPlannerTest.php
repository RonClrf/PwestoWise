<?php

namespace Tests\Unit;

use App\Services\VendorForecastPlanner;
use PHPUnit\Framework\TestCase;

class VendorForecastPlannerTest extends TestCase
{
    private function fixture(): array
    {
        $time = [];
        $rain = [];
        $gust = [];
        $feels = [];
        for ($i = 0; $i < 24; $i++) {
            $time[] = sprintf('2026-12-02T%02d:00', $i);
            $rain[] = ($i >= 11 && $i <= 15) ? 90 : 10;
            $gust[] = 12;
            $feels[] = 29;
        }
        return ['time' => $time, 'precipitation_probability' => $rain,
            'wind_gusts_10m' => $gust, 'apparent_temperature' => $feels];
    }

    public function test_fixed_shift_covers_all_ten_hours(): void
    {
        $result = (new VendorForecastPlanner)->analyze($this->fixture(), '2026-12-02', 7, 17, 'food');
        $this->assertSame(10, count($result['rows']));
        $this->assertSame('07:00', $result['from']);
        $this->assertSame('17:00', $result['to']);
        $this->assertGreaterThan(0, $result['higher_hours']);
    }

    public function test_optimized_shift_is_complete_not_just_two_hours(): void
    {
        $result = (new VendorForecastPlanner)->bestFlexible($this->fixture(), '2026-12-02', 10, 6, 22, 'clothing');
        $this->assertSame(10, $result['best']['duration']);
        $this->assertCount(10, $result['best']['rows']);
        $this->assertGreaterThanOrEqual(1, $result['candidate_count']);
    }

    public function test_rain_and_gusts_use_interval_end_and_temperature_uses_interval_start(): void
    {
        $data = $this->fixture();
        $data['precipitation_probability'] = [7 => 100, 8 => 15, 9 => 95];
        $data['precipitation'] = [7 => 20, 8 => 0.5, 9 => 9];
        $data['wind_gusts_10m'] = [7 => 80, 8 => 12, 9 => 60];
        $data['apparent_temperature'] = [7 => 31, 8 => 33];

        $result = (new VendorForecastPlanner)->analyze($data, '2026-12-02', 7, 9, 'food');

        $this->assertSame(['07:00', '08:00'], array_column($result['rows'], 'label'));
        $this->assertSame([15.0, 95.0], array_column($result['rows'], 'rain'));
        $this->assertSame([12.0, 60.0], array_column($result['rows'], 'gust'));
        $this->assertSame([31.0, 33.0], array_column($result['rows'], 'feels'));
        $this->assertSame(9.5, $result['rain_total']);
        $this->assertSame('08:00', $result['peak_rain_hour']);
        $this->assertSame(1, $result['higher_hours']);
    }

    public function test_final_interval_requires_its_closing_timestamp(): void
    {
        $data = $this->fixture();
        unset($data['time'][9]);

        $this->assertNull((new VendorForecastPlanner)->analyze($data, '2026-12-02', 7, 9, 'food'));
    }

    public function test_midnight_uses_the_next_dates_ending_observation(): void
    {
        $data = $this->fixture();
        $data['time'][] = '2026-12-03T00:00';
        $data['precipitation_probability'][] = 85;
        $data['wind_gusts_10m'][] = 55;

        $result = (new VendorForecastPlanner)->analyze($data, '2026-12-02', 23, 24, 'food');

        $this->assertSame('23:00', $result['rows'][0]['label']);
        $this->assertSame(85.0, $result['rows'][0]['rain']);
        $this->assertSame(55.0, $result['rows'][0]['gust']);
    }

    public function test_missing_hour_is_rejected_instead_of_hiding_gap(): void
    {
        $data = $this->fixture();
        $data['precipitation_probability'][8] = null;
        $this->assertNull((new VendorForecastPlanner)->analyze($data, '2026-12-02', 7, 17, 'food'));
    }

    public function test_score_is_bounded_and_responds_to_weather(): void
    {
        $planner = new VendorForecastPlanner;
        $this->assertLessThan($planner->riskScore(80, 50, 40), $planner->riskScore(10, 5, 29));
        $this->assertGreaterThanOrEqual(0, $planner->riskScore(0, 0, 0));
        $this->assertLessThanOrEqual(100, $planner->riskScore(100, 100, 50));
    }

    public function test_one_difficult_hour_is_not_hidden_by_a_low_average(): void
    {
        $data = $this->fixture();
        $planner = new VendorForecastPlanner;
        $baseline = $data;
        $baseline['precipitation_probability'] = array_fill(0, 24, 10);
        $normal = $planner->analyze($baseline, '2026-12-02', 7, 17, 'food');
        $spike = $planner->analyze($data, '2026-12-02', 7, 17, 'food');

        $this->assertGreaterThan($normal['avg_score'], $spike['avg_score']);
        $this->assertGreaterThan(0, $spike['higher_hours']);
        $this->assertGreaterThan($spike['average_hour_score'], $spike['avg_score']);
    }

    public function test_optional_rainfall_amount_is_used_without_breaking_old_payloads(): void
    {
        $planner = new VendorForecastPlanner;
        $data = $this->fixture();
        $before = $planner->analyze($data, '2026-12-02', 7, 17, 'food');
        $this->assertNull($before['rain_total']);
        $data['precipitation'] = array_fill(0, 24, 0.2);
        $after = $planner->analyze($data, '2026-12-02', 7, 17, 'food');
        $this->assertSame(2.0, $after['rain_total']);
        $this->assertCount(10, $after['rows']);
    }

    public function test_known_heavy_rain_still_prompts_preparation_with_partial_amounts(): void
    {
        $data = $this->fixture();
        $data['precipitation_probability'] = array_fill(0, 24, 10);
        $data['precipitation'] = [8 => 6.0, 9 => null];

        $result = (new VendorForecastPlanner)->analyze($data, '2026-12-02', 7, 9, 'food');

        $this->assertFalse($result['uses_rain_amount']);
        $this->assertNull($result['rain_total']);
        $this->assertSame(6.0, $result['rows'][0]['precipitation']);
        $this->assertNull($result['rows'][1]['precipitation']);
        $this->assertCount(1, $result['flagged']);
        $this->assertStringContainsString('heavy expected rainfall', $result['advice'][0]);
    }

    public function test_both_locations_use_one_scoring_basis_when_amounts_are_incomplete(): void
    {
        $planner = new VendorForecastPlanner;
        $data = $this->fixture();
        $unavailable = $planner->analyze($data, '2026-12-02', 7, 17, 'food');
        $data['precipitation'] = array_fill(0, 24, 0);
        $dry = $planner->analyze($data, '2026-12-02', 7, 17, 'food');

        $this->assertSame(0.0, $dry['rain_total']);
        $this->assertNotSame($dry['avg_score'], $unavailable['avg_score']);
        $this->assertSame([
            'uses_rain_amount' => false, 'primary' => $unavailable['avg_score'], 'other' => $unavailable['avg_score'],
        ], $planner->comparisonScores($dry, $unavailable));
        $this->assertTrue($planner->comparisonScores($dry, $dry)['uses_rain_amount']);
    }

    public function test_eight_hour_windows_are_ranked_on_a_common_basis(): void
    {
        $data = $this->fixture();
        $data['precipitation_probability'] = array_fill(0, 24, 80);
        $data['precipitation'] = array_fill(0, 24, 0);
        $data['precipitation'][8] = null;

        $options = (new VendorForecastPlanner)->bestFlexible($data, '2026-12-02', 8, 7, 17, 'general');

        $this->assertSame(3, $options['candidate_count']);
        $this->assertSame('07:00', $options['best']['from']);
        $this->assertSame('15:00', $options['best']['to']);
        $this->assertSame('08:00', $options['backup']['from']);
        $this->assertFalse($options['best']['uses_rain_amount']);
        $this->assertFalse($options['backup']['uses_rain_amount']);
        $this->assertEquals($options['best']['avg_score'], $options['backup']['avg_score']);
    }
}
