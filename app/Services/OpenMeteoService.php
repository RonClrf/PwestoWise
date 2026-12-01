<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

class OpenMeteoService
{
    private const TIMEZONE = 'Asia/Manila';

    private const HOURLY_UNITS = [
        'time' => 'iso8601',
        'precipitation_probability' => '%',
        'precipitation' => 'mm',
        'wind_gusts_10m' => 'km/h',
        'apparent_temperature' => '°C',
    ];

    public function __construct(private readonly ExternalHttp $http) {}

    public function resolveLocality(array $city, array $province): ?array
    {
        $searchName = trim(preg_replace('/^(?:(?:city|municipality)\s+of\s+)|\s+city$/i', '', $city['name']));
        $locality = $this->localityName($searchName);
        $expectedProvince = $this->provinceName($province['name']);
        $expectedRegion = $this->regionName($province['region'] ?? '');
        $cityRegion = $this->regionName($city['region'] ?? '');
        $region = $cityRegion ?: $expectedRegion;
        $ncr = $region === 'ncr' || $this->regionName($province['name']) === 'ncr';

        if (($expectedRegion !== '' && $cityRegion !== '' && $expectedRegion !== $cityRegion)
            || (! $ncr && isset($city['province']) && $this->provinceName($city['province']) !== $expectedProvince)) {
            return null;
        }

        $key = 'geocode:ph:v4:'.sha1(implode('|', [$city['code'], $locality, $province['code'], $expectedProvince, $region]));

        return Cache::remember($key, now()->addDay(), function () use ($searchName, $locality, $expectedProvince, $region, $ncr) {
            $payload = $this->http->get(
                rtrim(config('services.open_meteo.geocoding_url'), '/').'/v1/search',
                ['name' => $searchName, 'count' => 50, 'countryCode' => 'PH']
            )->json();

            if (! is_array($payload) || isset($payload['error'])
                || (! array_key_exists('results', $payload) && ! is_numeric($payload['generationtime_ms'] ?? null))) {
                throw new RuntimeException('The geocoder returned an unexpected response.');
            }
            $results = $payload['results'] ?? [];
            if (! is_array($results) || ! array_is_list($results)) {
                throw new RuntimeException('The geocoder returned an invalid list of locations.');
            }

            $matches = [];
            foreach ($results as $entry) {
                if (! is_array($entry) || ($entry['country_code'] ?? null) !== 'PH'
                    || ! in_array($entry['feature_code'] ?? null, ['PPLC', 'PPLA', 'PPLA2', 'PPLA3', 'PPLA4', 'PPL'], true)
                    || $this->localityName($entry['name'] ?? null) !== $locality
                    || ! $this->validNumber($entry['latitude'] ?? null, -90, 90)
                    || ! $this->validNumber($entry['longitude'] ?? null, -180, 180)) {
                    continue;
                }

                $candidateRegion = $this->regionName($entry['admin1'] ?? null);
                $candidateProvince = $this->provinceName($entry['admin2'] ?? null);
                $municipality = $this->localityName($entry['admin3'] ?? null);

                if ($ncr ? $candidateRegion !== 'ncr' : $candidateProvince !== $expectedProvince) {
                    continue;
                }
                if ($region !== '' && $candidateRegion !== '' && $candidateRegion !== $region) {
                    continue;
                }
                // GeoNames identifies the national capital's admin3 as a city district.
                $capital = $ncr && $locality === 'manila' && $entry['feature_code'] === 'PPLC';
                if ($municipality !== '' && $municipality !== $locality && ! $capital) {
                    continue;
                }
                if ($municipality === '' && $entry['feature_code'] === 'PPL') {
                    continue;
                }
                $matches[] = [
                    'name' => $entry['name'],
                    'latitude' => $entry['latitude'],
                    'longitude' => $entry['longitude'],
                    'municipality_matches' => $municipality === $locality || $capital,
                ];
            }

            if (count($matches) > 1) {
                $matches = array_values(array_filter($matches, static fn (array $entry) => $entry['municipality_matches']));
            }
            if (count($matches) !== 1) {
                return null;
            }

            return [
                'name' => $matches[0]['name'],
                'latitude' => (float) $matches[0]['latitude'],
                'longitude' => (float) $matches[0]['longitude'],
            ];
        });
    }

    public function hourlyForecast(float $latitude, float $longitude): array
    {
        // The provider's seven-day window rolls over at midnight in Manila.
        $day = now(self::TIMEZONE)->toDateString();
        $key = 'forecast:v4:'.sha1($latitude.'|'.$longitude.'|'.$day);

        return Cache::remember($key, now()->addMinutes(10), function () use ($latitude, $longitude) {
            $payload = $this->http->get(
                rtrim(config('services.open_meteo.forecast_url'), '/').'/v1/forecast',
                [
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'hourly' => 'precipitation_probability,precipitation,wind_gusts_10m,apparent_temperature',
                    'timezone' => self::TIMEZONE,
                    'forecast_days' => 7,
                ]
            )->json();

            return $this->validatedHourly($payload);
        });
    }

    private function validatedHourly(mixed $payload): array
    {
        $hourly = $payload['hourly'] ?? null;
        $times = $hourly['time'] ?? null;
        if (! is_array($payload) || ! is_array($hourly) || ! is_array($times) || ! array_is_list($times) || $times === []
            || ($payload['timezone'] ?? self::TIMEZONE) !== self::TIMEZONE
            || ($payload['utc_offset_seconds'] ?? 28800) !== 28800) {
            throw new RuntimeException('Weather data is temporarily incomplete or in an unexpected timezone.');
        }

        $previous = '';
        foreach ($times as $time) {
            if (! is_string($time) || ! preg_match('/\A(\d{4})-(\d{2})-(\d{2})T(?:[01]\d|2[0-3]):00\z/', $time, $parts)
                || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) || $time <= $previous) {
                throw new RuntimeException('Weather data contains invalid or duplicate hourly timestamps.');
            }
            $previous = $time;
        }

        foreach (self::HOURLY_UNITS as $field => $unit) {
            if ($field === 'precipitation' && ! array_key_exists($field, $hourly)) {
                continue;
            }
            if (array_key_exists('hourly_units', $payload) && ($payload['hourly_units'][$field] ?? null) !== $unit) {
                throw new RuntimeException('Weather data uses unexpected measurement units.');
            }
            if ($field === 'time') {
                continue;
            }

            $values = $hourly[$field] ?? null;
            if (! is_array($values) || ! array_is_list($values) || count($values) !== count($times)) {
                throw new RuntimeException('Weather data is temporarily incomplete.');
            }

            [$minimum, $maximum] = match ($field) {
                'precipitation_probability' => [0, 100],
                'apparent_temperature' => [-50, 70],
                default => [0, INF],
            };
            $validCount = 0;
            foreach ($values as $value) {
                if ($value === null) {
                    continue;
                }
                if (! $this->validNumber($value, $minimum, $maximum)) {
                    throw new RuntimeException('Weather data contains an invalid hourly measurement.');
                }
                $validCount++;
            }
            if ($field !== 'precipitation' && $validCount === 0) {
                throw new RuntimeException('Weather data is missing a required measurement series.');
            }
        }

        return $hourly;
    }

    private function validNumber(mixed $value, float $minimum, float $maximum): bool
    {
        return (is_int($value) || is_float($value)) && is_finite($value)
            && $value >= $minimum && $value <= $maximum;
    }

    private function localityName(mixed $value): string
    {
        return trim(preg_replace('/^(?:city of |municipality of )| city$/', '', $this->normalize($value)));
    }

    private function provinceName(mixed $value): string
    {
        return trim(preg_replace('/^province of | province$/', '', $this->normalize($value)));
    }

    private function regionName(mixed $value): string
    {
        $name = is_string($value) ? preg_replace('/^Region\s+[A-Z0-9-]+\s*\(([^)]+)\)$/i', '$1', trim($value)) : '';

        return match ($normalized = $this->normalize($name)) {
            'metro manila', 'national capital region', 'national capital region ncr', 'ncr', 'metropolitan manila' => 'ncr',
            'cordillera administrative region', 'cordillera administrative region car', 'car' => 'cordillera',
            'bangsamoro autonomous region in muslim mindanao barmm', 'bangsamoro autonomous region in muslim mindanao',
            'autonomous region in muslim mindanao', 'barmm' => 'bangsamoro',
            default => $normalized,
        };
    }

    private function normalize(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9 ]/', ' ',
            strtolower(Str::ascii(PsgcService::cleanPlaceName($value))))));
    }
}
