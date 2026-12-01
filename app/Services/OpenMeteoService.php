<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

class OpenMeteoService
{
    /**
     * Resolve a locality NAME supplied by PSGC. Coordinates are never hard-coded.
     * Refuse ambiguous or conflicting place matches rather than guessing.
     */
    public function resolveLocality(string $city, string $province): ?array
    {
        $cleanCity = PsgcService::cleanPlaceName($city);
        $cleanProvince = PsgcService::cleanPlaceName($province);

        $searchName = preg_replace('/^City\s+of\s+/i', '', $cleanCity);
        $searchName = trim((string) preg_replace('/\s+City$/i', '', (string) $searchName));
        $cacheKey = 'geocode:ph:v3:'.sha1($searchName.'|'.$cleanProvince);

        return Cache::remember($cacheKey, now()->addDay(), function () use ($cleanCity, $cleanProvince, $searchName) {
            $response = ExternalHttp::client()->get(
                rtrim(config('services.open_meteo.geocoding_url'), '/').'/v1/search',
                ['name' => $searchName, 'count' => 50, 'countryCode' => 'PH']
            );
            $response->throw();
            $results = $response->json('results', []);
            if (!is_array($results)) {
                throw new RuntimeException('The geocoder returned an unexpected response.');
            }

            $normalize = static fn ($value): string => trim((string) preg_replace(
                '/\s+/',
                ' ',
                (string) preg_replace('/[^a-z0-9 ]/i', ' ', strtolower(Str::ascii(PsgcService::cleanPlaceName((string) $value))))
            ));
            $stripCity = static fn (string $normalized): string => trim((string) preg_replace(
                '/^(?:city of )|(?: city)$/',
                '',
                $normalized
            ));
            $stripProvince = static fn (string $normalized): string => trim((string) preg_replace(
                '/^(?:province of )|(?: province)$/',
                '',
                $normalized
            ));

            $rawCity = $normalize($cleanCity);
            $expectedCity = $normalize($searchName);
            $expectedProvince = $stripProvince($normalize($cleanProvince));
            // PSGC may call NCR "Metro Manila" while GeoNames uses
            // "National Capital Region". Match these known aliases only.
            $provinceAliases = [$expectedProvince];
            if (in_array($expectedProvince, ['metro manila', 'national capital region', 'ncr', 'metropolitan manila'], true)) {
                $provinceAliases = ['metro manila', 'national capital region', 'ncr', 'metropolitan manila'];
            }

            $exactCity = array_values(array_filter($results, static function ($entry) use ($normalize, $stripCity, $rawCity, $expectedCity) {
                if (!is_array($entry) || ($entry['country_code'] ?? '') !== 'PH'
                    || !isset($entry['latitude'], $entry['longitude'])) {
                    return false;
                }
                $entryName = $normalize($entry['name'] ?? '');

                return $entryName === $rawCity || $stripCity($entryName) === $expectedCity;
            }));

            $inProvince = array_values(array_filter($exactCity, static function ($entry) use ($normalize, $stripProvince, $provinceAliases) {
                foreach (['admin1', 'admin2', 'admin3', 'admin4'] as $level) {
                    if (isset($entry[$level]) && in_array($stripProvince($normalize($entry[$level])), $provinceAliases, true)) {
                        return true;
                    }
                }

                return false;
            }));

            $matches = $inProvince;
            // Only permit a single candidate without provincial fields. This avoids
            // silently choosing a wrong same-named town from another province.
            if (!$matches && count($exactCity) === 1) {
                $only = $exactCity[0];
                $hasAdmin = collect(['admin1', 'admin2', 'admin3', 'admin4'])
                    ->contains(fn ($level) => !empty($only[$level]));
                if (!$hasAdmin) {
                    $matches = $exactCity;
                }
            }

            if (count($matches) > 1) {
                $matches = $this->disambiguateMatches($matches, $rawCity, $expectedCity, $normalize, $stripCity);
            }

            if (count($matches) !== 1) {
                return null;
            }

            return [
                'name' => (string) $matches[0]['name'],
                'latitude' => (float) $matches[0]['latitude'],
                'longitude' => (float) $matches[0]['longitude'],
            ];
        });
    }

    public function hourlyForecast(float $latitude, float $longitude): array
    {
        $key = 'forecast:v3:'.sha1($latitude.'|'.$longitude.'|Asia/Manila');

        return Cache::remember($key, now()->addMinutes(10), function () use ($latitude, $longitude) {
            $response = ExternalHttp::client()->get(
                rtrim(config('services.open_meteo.forecast_url'), '/').'/v1/forecast',
                [
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'hourly' => 'precipitation_probability,precipitation,wind_gusts_10m,apparent_temperature,weather_code,temperature_2m',
                    'timezone' => 'Asia/Manila',
                    'forecast_days' => 7,
                ]
            );
            $response->throw();
            $hourly = $response->json('hourly');
            if (!is_array($hourly) || !isset($hourly['time'], $hourly['precipitation_probability'], $hourly['wind_gusts_10m'], $hourly['apparent_temperature'])
                || count($hourly['time']) !== count($hourly['precipitation_probability'])
                || count($hourly['time']) !== count($hourly['wind_gusts_10m'])
                || count($hourly['time']) !== count($hourly['apparent_temperature'])) {
                throw new RuntimeException('Weather data is temporarily incomplete.');
            }

            return $hourly;
        });
    }

    private function disambiguateMatches(
        array $matches,
        string $rawCity,
        string $expectedCity,
        callable $normalize,
        callable $stripCity
    ): array {
        $narrow = static function (array $items, callable $predicate): array {
            $filtered = array_values(array_filter($items, $predicate));

            return $filtered !== [] ? $filtered : $items;
        };

        // Exclude islands/airports/facilities when populated settlements exist.
        $matches = $narrow($matches, static fn (array $e) => str_starts_with((string) ($e['feature_code'] ?? ''), 'PPL'));
        if (count($matches) === 1) {
            return $matches;
        }

        // Prefer entries whose municipality/city level (admin3) matches the locality itself.
        $matches = $narrow($matches, static function (array $e) use ($normalize, $stripCity, $expectedCity) {
            $admin3 = $stripCity(trim((string) preg_replace('/^municipality of /', '', $normalize($e['admin3'] ?? ''))));

            return $admin3 === $expectedCity;
        });
        if (count($matches) === 1) {
            return $matches;
        }

        $matches = $narrow($matches, static fn (array $e) => $normalize($e['name'] ?? '') === $rawCity);
        if (count($matches) === 1) {
            return $matches;
        }

        return $narrow($matches, static fn (array $e) => in_array($e['feature_code'] ?? '', ['PPLC', 'PPLA', 'PPLA2', 'PPLA3'], true));
    }
}
