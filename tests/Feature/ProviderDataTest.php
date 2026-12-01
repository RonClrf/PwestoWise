<?php

namespace Tests\Feature;

use App\Services\OpenMeteoService;
use App\Services\PsgcService;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ProviderDataTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public static function unconfirmedPlaces(): array
    {
        return [
            'island' => [['feature_code' => 'ISL']],
            'missing province' => [['admin2' => null]],
            'wrong province' => [['admin2' => 'Province of Bulacan']],
            'wrong region' => [['admin1' => 'Central Luzon']],
            'wrong municipality' => [['admin3' => 'Gamu']],
            'unconfirmed generic settlement' => [['feature_code' => 'PPL', 'admin3' => null]],
            'wrong country' => [['country_code' => 'ID']],
            'non-numeric coordinates' => [['latitude' => '17.15']],
            'out of range longitude' => [['longitude' => 182.0]],
        ];
    }

    #[DataProvider('unconfirmedPlaces')]
    public function test_unconfirmed_places_are_rejected(array $overrides): void
    {
        Http::fake(['*/v1/search*' => Http::response(['results' => [$this->ilagan($overrides)]])]);

        $this->assertNull($this->resolveIlagan());
        Http::assertSentCount(1);
    }

    public function test_multiple_equally_supported_places_are_ambiguous(): void
    {
        Http::fake(['*/v1/search*' => Http::response(['results' => [
            $this->ilagan(),
            $this->ilagan(['latitude' => 17.2]),
        ]])]);

        $this->assertNull($this->resolveIlagan());
    }

    public function test_unique_municipal_evidence_breaks_an_otherwise_ambiguous_match(): void
    {
        Http::fake(['*/v1/search*' => Http::response(['results' => [
            $this->ilagan(),
            $this->ilagan(['admin3' => null, 'latitude' => 17.2]),
        ]])]);

        $this->assertSame(['name' => 'Ilagan', 'latitude' => 17.15, 'longitude' => 121.73], $this->resolveIlagan());
    }

    public function test_duplicate_psgc_records_do_not_poison_the_cache(): void
    {
        $province = ['code' => '0203100000', 'name' => 'Isabela', 'region' => 'Region II (Cagayan Valley)'];
        Http::fake(['*/provinces' => Http::sequence()->push(['data' => [$province, $province]])->push(['data' => [$province]])]);
        $psgc = app(PsgcService::class);

        $this->assertProviderRejects(fn () => $psgc->provinces());
        $this->assertSame([$province], $psgc->provinces());
        $this->assertSame([$province], $psgc->provinces());
        Http::assertSentCount(2);
    }

    public function test_valid_province_can_have_an_empty_municipality_list(): void
    {
        Http::fake([
            '*/provinces' => Http::response([['code' => '0203100000', 'name' => 'Isabela']]),
            '*/cities-municipalities' => Http::response(['data' => []]),
        ]);

        $this->assertSame([], app(PsgcService::class)->citiesForProvince('0203100000'));
    }

    public function test_invalid_forecast_schema_is_rejected_until_a_valid_response_arrives(): void
    {
        $payload = $this->forecast();
        $duplicate = $payload;
        $duplicate['hourly']['time'][1] = $duplicate['hourly']['time'][0];
        $wrongUnits = $payload;
        $wrongUnits['hourly_units']['wind_gusts_10m'] = 'm/s';
        $wrongZone = $payload;
        $wrongZone['timezone'] = 'UTC';
        Http::fake(['*/v1/forecast*' => Http::sequence()
            ->push($duplicate)->push($wrongUnits)->push($wrongZone)->push($payload)]);
        $weather = app(OpenMeteoService::class);

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->assertProviderRejects(fn () => $weather->hourlyForecast(17.15, 121.73));
        }
        $this->assertSame($payload['hourly'], $weather->hourlyForecast(17.15, 121.73));
        $this->assertSame($payload['hourly'], $weather->hourlyForecast(17.15, 121.73));
        Http::assertSentCount(4);
    }

    public function test_only_transient_failures_are_retried(): void
    {
        $payload = $this->forecast();
        Http::fake(['*/v1/forecast*' => Http::sequence()
            ->pushStatus(503)->push($payload)->pushStatus(429)->push($payload)]);
        $weather = app(OpenMeteoService::class);

        $this->assertSame($payload['hourly'], $weather->hourlyForecast(17.15, 121.73));
        $this->assertProviderRejects(fn () => $weather->hourlyForecast(17.61, 121.73));
        Http::assertSentCount(3);
        $this->assertSame($payload['hourly'], $weather->hourlyForecast(17.61, 121.73));
        Http::assertSentCount(4);
    }

    public function test_forecast_cache_is_refreshed_when_manila_crosses_midnight(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-01T23:59:00+08:00'));
        $payload = $this->forecast();
        Http::fake(['*/v1/forecast*' => Http::response($payload)]);
        $weather = app(OpenMeteoService::class);

        $weather->hourlyForecast(17.15, 121.73);
        $this->travel(2)->minutes();
        $this->assertSame($payload['hourly'], $weather->hourlyForecast(17.15, 121.73));
        Http::assertSentCount(2);
    }

    private function assertProviderRejects(callable $load): void
    {
        try {
            $load();
            $this->fail('The provider response was unexpectedly accepted.');
        } catch (RuntimeException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }
    }

    private function resolveIlagan(): ?array
    {
        return app(OpenMeteoService::class)->resolveLocality(
            ['code' => '0203114000', 'name' => 'City of Ilagan', 'region' => 'Region II (Cagayan Valley)'],
            ['code' => '0203100000', 'name' => 'Isabela', 'region' => 'Region II (Cagayan Valley)'],
        );
    }

    private function ilagan(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Ilagan', 'feature_code' => 'PPLA2', 'country_code' => 'PH',
            'admin1' => 'Cagayan Valley', 'admin2' => 'Province of Isabela', 'admin3' => 'Ilagan City',
            'latitude' => 17.15, 'longitude' => 121.73,
        ], $overrides);
    }

    private function forecast(): array
    {
        return [
            'timezone' => 'Asia/Manila', 'utc_offset_seconds' => 28800,
            'hourly_units' => [
                'time' => 'iso8601', 'precipitation_probability' => '%', 'precipitation' => 'mm',
                'wind_gusts_10m' => 'km/h', 'apparent_temperature' => '°C',
            ],
            'hourly' => [
                'time' => ['2026-12-02T07:00', '2026-12-02T08:00', '2026-12-02T09:00'],
                'precipitation_probability' => [0, 10, 20],
                'precipitation' => [0, null, 0.1],
                'wind_gusts_10m' => [10, 12, 14],
                'apparent_temperature' => [30, 31, 32],
            ],
        ];
    }
}
