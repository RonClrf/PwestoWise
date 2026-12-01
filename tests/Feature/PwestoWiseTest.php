<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PwestoWiseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();
    }

    private function places(): array
    {
        return [
            ['code' => '0209', 'name' => 'Cagayan'],
            ['code' => '0308', 'name' => 'Isabela'],
        ];
    }

    private function cities(): array
    {
        return [
            ['code' => '021501000', 'name' => 'City of Tuguegarao'],
            ['code' => '021502000', 'name' => 'Solana'],
        ];
    }

    private function hourly(): array
    {
        $time = [];
        $rain = [];
        $gust = [];
        $feels = [];
        $date = now('Asia/Manila')->addDay()->toDateString();
        for ($hour = 0; $hour < 24; $hour++) {
            $time[] = sprintf('%sT%02d:00', $date, $hour);
            $rain[] = $hour >= 13 && $hour <= 15 ? 80 : 18;
            $gust[] = $hour >= 13 && $hour <= 15 ? 49 : 12;
            $feels[] = $hour >= 11 && $hour <= 15 ? 38 : 32;
        }
        return compact('time') + [
            'precipitation_probability' => $rain,
            'wind_gusts_10m' => $gust,
            'apparent_temperature' => $feels,
        ];
    }

    private function fakeServices(bool $failForecast = false, bool $missingHourly = false, bool $failComparison = false, ?array $hourly = null): void
    {
        $hourly ??= $this->hourly();
        if ($missingHourly) array_pop($hourly['time']);
        Http::fake(function (Request $request) use ($hourly, $failForecast, $failComparison) {
            $url = $request->url();
            if (str_contains($url, 'psgc.cloud/api/v2/provinces/0209/cities-municipalities')) {
                return Http::response($this->cities(), 200);
            }
            if (str_contains($url, 'psgc.cloud/api/v2/provinces/0308/cities-municipalities')) {
                return Http::response([['code' => '023114000', 'name' => 'City of Ilagan']], 200);
            }
            if (str_contains($url, 'psgc.cloud/api/v2/provinces')) {
                return Http::response($this->places(), 200);
            }
            if (str_contains($url, 'geocoding-api.open-meteo.com/v1/search')) {
                $name = (string) ($request->data()['name'] ?? 'Tuguegarao');
                return Http::response(['results' => [[
                    'name' => $name,
                    'country_code' => 'PH',
                    'feature_code' => 'PPLA3',
                    'admin2' => $name === 'Ilagan' ? 'Isabela' : 'Cagayan',
                    'latitude' => match ($name) {
                        'Ilagan' => 17.15,
                        'Solana' => 17.65,
                        default => 17.61,
                    },
                    'longitude' => $name === 'Solana' ? 121.69 : 121.73,
                ]]], 200);
            }
            if (str_contains($url, 'api.open-meteo.com/v1/forecast')) {
                if (in_array((float) ($request->data()['latitude'] ?? 0), [17.15, 17.65], true)) {
                    if ($failComparison) {
                        return Http::response(['error' => 'Down'], 503);
                    }
                    $hourly['precipitation_probability'][8] = 91;
                    $hourly['precipitation'] ??= array_fill(0, count($hourly['time']), null);
                    $hourly['precipitation'][8] = 6.2;
                    $hourly['wind_gusts_10m'][8] = 57;
                    $hourly['apparent_temperature'][7] = 40.5;
                }
                return $failForecast ? Http::response(['error' => 'Down'], 503)
                    : Http::response(['hourly' => $hourly], 200);
            }
            throw new \RuntimeException('Unexpected test request: '.$url);
        });
    }

    private function input(array $overrides = []): array
    {
        return array_replace([
            'province_code' => '0209',
            'city_code' => '021501000',
            'business_type' => 'food',
            'market_date' => now('Asia/Manila')->addDay()->toDateString(),
            'schedule_mode' => 'fixed',
            'open_hour' => 7,
            'close_hour' => 17,
        ], $overrides);
    }

    public function test_home_shows_vendor_planner_and_data_credit(): void
    {
        $this->fakeServices();
        $this->get('/')->assertOk()->assertSee('PwestoWise')
            ->assertSee('Open-Meteo.com')->assertSee('PSGC Cloud')
            ->assertSee('/plan#forecast-results')
            ->assertSee('Plan a day')->assertDontSee('How it works')
            ->assertDontSee('id="how-it-works"', false);
    }

    public function test_valid_cities_come_from_selected_psgc_province(): void
    {
        $this->fakeServices();
        $this->get('/locations/0209/cities')->assertOk()->assertJsonPath('cities.0.code', '021501000');
        $this->get('/locations/9999/cities')->assertStatus(422);
    }

    public function test_fixed_ten_hour_shift_uses_chained_api_requests_and_advice(): void
    {
        $this->fakeServices();
        $this->post('/plan', $this->input())->assertOk()->assertSee('Hour-by-hour outlook')
            ->assertSee('Hourly weather details')->assertDontSee('id="comparison-results"', false)
            ->assertSee('07:00')->assertSee('17:00')->assertSee('Food stall');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/v1/forecast')
            && (float) ($r->data()['latitude'] ?? 0) === 17.61
            && str_contains((string) ($r->data()['hourly'] ?? ''), 'wind_gusts_10m'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/v1/search')
            && ($r->data()['name'] ?? '') === 'Tuguegarao');
    }

    public function test_flexible_schedule_recommends_a_full_ten_hour_window(): void
    {
        $this->fakeServices();
        $payload = $this->input([
            'schedule_mode' => 'flexible', 'duration_hours' => 10,
            'earliest_hour' => 6, 'latest_hour' => 22,
        ]);
        unset($payload['open_hour'], $payload['close_hour']);
        $this->post('/plan', $payload)->assertOk()->assertSee('recommended')
            ->assertSee('Hour-by-hour outlook');
    }

    public function test_location_comparison_reuses_identical_operating_hours(): void
    {
        $this->fakeServices();
        $this->post('/plan', $this->input(['compare_city_code' => '021502000']))
            ->assertOk()->assertSee('Location comparison')
            ->assertSeeInOrder([
                'Market day outlook', 'Avg. hourly rain chance', 'Peak wind gust',
                'Warmest feels-like', 'Hours needing attention', 'Hour-by-hour outlook',
                'Hourly weather details', 'Hourly weather comparison',
                '07:00', 'City of Tuguegarao, Cagayan', '18%', '12 km/h', '32.0°C', 'Lower',
                'Solana, Cagayan', '91%', '6.2 mm', '57 km/h', '40.5°C', 'Higher',
                '08:00', 'City of Tuguegarao, Cagayan', 'Solana, Cagayan',
                '16:00', 'City of Tuguegarao, Cagayan', 'Solana, Cagayan',
            ]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/v1/forecast')
            && (float) ($r->data()['latitude'] ?? 0) === 17.65);
    }

    public function test_cross_province_comparison_displays_second_location_statistics_and_hourly_values(): void
    {
        $this->fakeServices();
        $this->post('/plan', $this->input([
            'compare_province_code' => '0308',
            'compare_city_code' => '023114000',
        ]))->assertOk()
            ->assertSee('id="compare_province_code"', false)
            ->assertSee('value="0308" selected', false)
            ->assertSee('value="023114000" selected', false)
            ->assertSee('href="#comparison-results"', false)
            ->assertSeeInOrder([
                'Hourly weather details', 'COMPARISON LOCATION', 'City of Ilagan, Isabela',
                'Avg. hourly rain chance', 'Peak wind gust', '57 km/h', 'Warmest feels-like', '40.5°C',
                'Hourly weather comparison', '07:00', 'City of Tuguegarao, Cagayan',
                'City of Ilagan, Isabela', '91%', '6.2 mm', '57 km/h', '40.5°C',
            ]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/v1/forecast')
            && (float) ($r->data()['latitude'] ?? 0) === 17.15);
    }

    public function test_main_report_is_available_without_a_municipality_from_the_comparison_province(): void
    {
        $this->fakeServices();
        $this->post('/plan', $this->input(['compare_province_code' => '0308']))
            ->assertOk()
            ->assertSee('Hourly weather details')
            ->assertSee('Your main forecast is ready.')
            ->assertDontSee('Hourly weather comparison');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/provinces/0308/cities-municipalities'));
    }

    public function test_report_survives_invalid_and_duplicate_optional_comparisons(): void
    {
        $this->fakeServices();

        foreach ([
            ['compare_province_code' => ['0231'], 'compare_city_code' => '023114000'],
            ['compare_city_code' => '021501000'],
            ['compare_city_code' => 'invalid city'],
        ] as $optional) {
            $this->post('/plan', $this->input($optional))->assertOk()
                ->assertSee('Hourly weather details')
                ->assertSee('Choose a valid, different municipality to compare.')
                ->assertDontSee('Hourly weather comparison');
        }
        Http::assertSentCount(4);
    }

    public function test_report_survives_a_comparison_only_provider_outage(): void
    {
        $this->fakeServices(failComparison: true);
        $this->post('/plan', $this->input([
            'compare_province_code' => '0308', 'compare_city_code' => '023114000',
        ]))->assertOk()
            ->assertSee('Hourly weather details')
            ->assertSee('Comparison weather is temporarily unavailable.')
            ->assertDontSee('Hourly weather comparison');
    }

    public function test_the_current_hour_is_available_to_fixed_alternatives_at_an_exact_hour(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-01T07:00:00+08:00'));
        $hourly = $this->hourly();
        $hourly['time'] = str_replace('2026-12-02', '2026-12-01', $hourly['time']);
        $hourly['precipitation_probability'] = array_fill(0, 24, 95);
        array_splice($hourly['precipitation_probability'], 8, 8, array_fill(0, 8, 5));
        $hourly['wind_gusts_10m'] = array_fill(0, 24, 10);
        $hourly['apparent_temperature'] = array_fill(0, 24, 28);
        $this->fakeServices(hourly: $hourly);
        $input = $this->input(['market_date' => '2026-12-01', 'open_hour' => 12, 'close_hour' => 20]);

        $this->post('/plan', $input)->assertOk()
            ->assertViewHas('alternative', fn (array $window) => $window['from'] === '07:00' && $window['to'] === '15:00');

        $this->travel(1)->minutes();
        $this->post('/plan', $input)->assertOk()
            ->assertViewHas('alternative', fn (array $window) => $window['from'] === '08:00');
        $this->postJson('/plan', array_replace($input, ['open_hour' => 7, 'close_hour' => 15]))
            ->assertUnprocessable()->assertJsonValidationErrors('open_hour');
    }

    public function test_the_last_day_of_the_manila_forecast_contains_the_requested_eight_hours(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-01T00:02:00+08:00'));
        $hourly = $this->hourly();
        $hourly['time'] = str_replace('2026-12-02', '2026-12-07', $hourly['time']);
        $this->fakeServices(hourly: $hourly);

        $this->post('/plan', $this->input(['market_date' => '2026-12-07', 'close_hour' => 15]))
            ->assertOk()->assertViewHas('result', fn (array $window) => $window['duration'] === 8);

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/v1/forecast')
            && $request->data()['timezone'] === 'Asia/Manila' && (int) $request->data()['forecast_days'] === 7);
    }

    public function test_comparison_city_must_belong_to_its_own_province(): void
    {
        $this->fakeServices();
        $this->post('/plan', $this->input([
            'compare_province_code' => '0308',
            'compare_city_code' => '021502000',
        ]))->assertOk()
            ->assertSee('Hourly weather details')
            ->assertSee('Choose a city or municipality in the comparison province.')
            ->assertDontSee('Hourly weather comparison');
        Http::assertNotSent(fn (Request $r) => ($r->data()['name'] ?? '') === 'Solana');
    }

    public function test_invalid_city_is_not_sent_to_geocoder(): void
    {
        $this->fakeServices();
        $this->post('/plan', $this->input(['city_code' => '021599999']))
            ->assertOk()->assertSee('does not belong to this province');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/v1/search'));
    }

    public function test_unavailable_weather_api_shows_friendly_message(): void
    {
        $this->fakeServices(failForecast: true);
        $this->post('/plan', $this->input())->assertOk()
            ->assertSee('The weather service could not complete your request.');
    }

    public function test_incomplete_forecast_is_not_reported_as_full_shift(): void
    {
        $this->fakeServices(missingHourly: true);
        $this->post('/plan', $this->input())->assertOk()
            ->assertSee('The weather service could not complete your request.');
    }

    public function test_invalid_operating_window_is_rejected(): void
    {
        $this->fakeServices();
        $this->from('/')->post('/plan', $this->input(['open_hour' => 8, 'close_hour' => 8]))
            ->assertRedirect('/')->assertSessionHasErrors('close_hour');
    }

    public function test_invalid_flexible_duration_is_rejected(): void
    {
        $this->fakeServices();
        $payload = $this->input([
            'schedule_mode' => 'flexible', 'duration_hours' => 10,
            'earliest_hour' => 14, 'latest_hour' => 20,
        ]);
        unset($payload['open_hour'], $payload['close_hour']);
        $this->from('/')->post('/plan', $payload)->assertRedirect('/')
            ->assertSessionHasErrors('duration_hours');
    }

    public function test_date_outside_forecast_range_is_rejected(): void
    {
        $this->fakeServices();
        $this->from('/')->post('/plan', $this->input([
            'market_date' => now('Asia/Manila')->addDays(8)->toDateString(),
        ]))->assertRedirect('/')->assertSessionHasErrors('market_date');
    }

    public function test_real_world_psgc_names_and_province_prefixes_resolve_cleanly(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();
            if (str_contains($url, 'psgc.cloud/api/v2/provinces/0201500000/cities-municipalities')) {
                return Http::response([
                    'data' => [
                        ['code' => '0201529000', 'name' => 'Tuguegarao City '],
                        ['code' => '0201519000', 'name' => "Pe\u{00c3}\u{00b1}ablanca"],
                    ],
                ], 200);
            }
            if (str_contains($url, 'psgc.cloud/api/v2/provinces')) {
                return Http::response([
                    'data' => [
                        ['code' => '0201500000', 'name' => 'Cagayan'],
                    ],
                ], 200);
            }
            if (str_contains($url, 'geocoding-api.open-meteo.com/v1/search')) {
                $name = (string) ($request->data()['name'] ?? '');
                if ($name === 'Tuguegarao') {
                    return Http::response(['results' => [
                        [
                            'name' => 'Tuguegarao City',
                            'country_code' => 'PH',
                            'feature_code' => 'PPLA',
                            'admin1' => 'Cagayan Valley',
                            'admin2' => 'Province of Cagayan',
                            'admin3' => 'Tuguegarao City',
                            'latitude' => 17.61577,
                            'longitude' => 121.72285,
                        ],
                        [
                            'name' => 'Tuguegarao',
                            'country_code' => 'PH',
                            'feature_code' => 'PPL',
                            'admin1' => 'Cagayan Valley',
                            'admin2' => 'Province of Isabela',
                            'admin3' => 'Echague',
                            'latitude' => 16.7088,
                            'longitude' => 121.6907,
                        ],
                    ]], 200);
                }
                return Http::response(['results' => [[
                    'name' => 'Peñablanca',
                    'country_code' => 'PH',
                    'feature_code' => 'PPL',
                    'admin2' => 'Province of Cagayan',
                    'admin3' => 'Peñablanca',
                    'latitude' => 17.63342,
                    'longitude' => 121.78117,
                ]]], 200);
            }
            if (str_contains($url, 'api.open-meteo.com/v1/forecast')) {
                return Http::response(['hourly' => $this->hourly()], 200);
            }
            throw new \RuntimeException('Unexpected test request: '.$url);
        });

        $this->get('/locations/0201500000/cities')
            ->assertOk()
            ->assertJsonPath('cities.0.name', 'Tuguegarao City')
            ->assertJsonPath('cities.1.name', 'Peñablanca');

        $this->post('/plan', $this->input([
            'province_code' => '0201500000',
            'city_code' => '0201529000',
            'compare_city_code' => '0201519000',
        ]))->assertOk()
            ->assertSee('Tuguegarao City, Cagayan')
            ->assertSee('Peñablanca, Cagayan');
    }

    public function test_geocoder_prefers_city_settlement_over_island_in_same_province(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();
            if (str_contains($url, 'psgc.cloud/api/v2/provinces/0702200000/cities-municipalities')) {
                return Http::response([
                    ['code' => '0702217000', 'name' => 'City of Cebu'],
                ], 200);
            }
            if (str_contains($url, 'psgc.cloud/api/v2/provinces')) {
                return Http::response([
                    ['code' => '0702200000', 'name' => 'Cebu'],
                ], 200);
            }
            if (str_contains($url, 'geocoding-api.open-meteo.com/v1/search')) {
                return Http::response(['results' => [
                    [
                        'name' => 'Cebu',
                        'country_code' => 'PH',
                        'feature_code' => 'ISL',
                        'admin2' => 'Province of Cebu',
                        'latitude' => 10.33333,
                        'longitude' => 123.75,
                    ],
                    [
                        'name' => 'Cebu City',
                        'country_code' => 'PH',
                        'feature_code' => 'PPLA',
                        'admin2' => 'Province of Cebu',
                        'admin3' => 'Cebu City',
                        'latitude' => 10.31672,
                        'longitude' => 123.89071,
                    ],
                ]], 200);
            }
            if (str_contains($url, 'api.open-meteo.com/v1/forecast')) {
                return Http::response(['hourly' => $this->hourly()], 200);
            }
            throw new \RuntimeException('Unexpected test request: '.$url);
        });

        $this->post('/plan', $this->input([
            'province_code' => '0702200000',
            'city_code' => '0702217000',
        ]))->assertOk()->assertSee('City of Cebu, Cebu');

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/v1/forecast')
            && abs((float) ($r->data()['latitude'] ?? 0) - 10.31672) < 0.0001);
    }

    public function test_invalid_psgc_payload_is_not_cached_as_empty_list(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            return $calls === 1
                ? Http::response('not-json', 200, ['Content-Type' => 'text/plain'])
                : Http::response([['code' => '0209', 'name' => 'Cagayan']], 200);
        });

        $this->get('/')->assertOk()->assertSee('temporarily unavailable');
        $this->get('/')->assertOk()->assertSee('Cagayan')->assertDontSee('temporarily unavailable');
    }

    public function test_weather_dashboard_has_accessible_working_controls(): void
    {
        $this->fakeServices();
        $this->post('/plan', $this->input())->assertOk()
            ->assertSee('Copy summary')
            ->assertSee('Print plan')
            ->assertSee('data-metric="rain"', false)
            ->assertSee('data-metric="gust"', false)
            ->assertSee('data-metric="feels"', false)
            ->assertSee('Today')
            ->assertSee('Tomorrow');
    }

    public function test_metro_manila_administrative_alias_resolves_manila(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();
            if (str_contains($url, '/provinces/1374000000/cities-municipalities')) {
                return Http::response([['code' => '1374010000', 'name' => 'City of Manila']], 200);
            }
            if (str_contains($url, 'psgc.cloud/api/v2/provinces')) {
                return Http::response([['code' => '1374000000', 'name' => 'Metro Manila']], 200);
            }
            if (str_contains($url, '/v1/search')) {
                return Http::response(['results' => [[
                    'name' => 'Manila', 'country_code' => 'PH', 'feature_code' => 'PPLC',
                    'admin1' => 'National Capital Region',
                    'admin2' => 'Capital District', 'admin3' => 'Santa Cruz',
                    'latitude' => 14.6, 'longitude' => 120.98,
                ]]], 200);
            }
            if (str_contains($url, '/v1/forecast')) {
                return Http::response(['hourly' => $this->hourly()], 200);
            }
            throw new \RuntimeException('Unexpected test request: '.$url);
        });
        $this->post('/plan', $this->input([
            'province_code' => '1374000000', 'city_code' => '1374010000',
        ]))->assertOk()->assertSee('City of Manila, Metro Manila')
            ->assertSee('Hourly weather details');
    }
}
