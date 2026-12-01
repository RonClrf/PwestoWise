<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use RuntimeException;

class PsgcService
{
    public function __construct(private readonly ExternalHttp $http) {}

    public function provinces(): array
    {
        return $this->getList('provinces', 'psgc:v3:provinces');
    }

    public function citiesForProvince(string $provinceCode): array
    {
        if (! $this->findByCode($this->provinces(), $provinceCode)) {
            throw new InvalidArgumentException('The selected province is not on the PSGC list.');
        }

        return $this->getList(
            'provinces/'.rawurlencode($provinceCode).'/cities-municipalities',
            'psgc:v3:province:'.$provinceCode.':cities'
        );
    }

    public function findByCode(array $places, string $code): ?array
    {
        foreach ($places as $place) {
            if (isset($place['code']) && (string) $place['code'] === $code) {
                return $place;
            }
        }
        return null;
    }

    public static function cleanPlaceName(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        // PSGC Cloud v2 occasionally double-encodes UTF-8 characters (e.g. "PeÃ±ablanca").
        $repaired = @mb_convert_encoding($trimmed, 'ISO-8859-1', 'UTF-8');
        if (is_string($repaired)
            && $repaired !== $trimmed
            && mb_check_encoding($repaired, 'UTF-8')
            && @mb_convert_encoding($repaired, 'UTF-8', 'ISO-8859-1') === $trimmed) {
            return $repaired;
        }

        return $trimmed;
    }

    private function getList(string $endpoint, string $cacheKey): array
    {
        return Cache::remember($cacheKey, now()->addDay(), function () use ($endpoint) {
            $url = rtrim(config('services.psgc.base_url'), '/').'/'.$endpoint;
            $payload = $this->http->get($url)->json();

            if (!is_array($payload)) {
                throw new RuntimeException('PSGC returned an unexpected place list.');
            }

            // PSGC Cloud v2 collections are arrays; this also supports a data wrapper.
            $items = array_is_list($payload) ? $payload : ($payload['data'] ?? null);
            if (!is_array($items) || !array_is_list($items)) {
                throw new RuntimeException('PSGC returned an unexpected place list.');
            }

            if ($endpoint === 'provinces' && $items === []) {
                throw new RuntimeException('PSGC returned an empty province list.');
            }

            $places = [];
            foreach ($items as $item) {
                if (! is_array($item) || ! is_string($item['code'] ?? null)
                    || ! preg_match('/\A[0-9]{4,12}\z/', $item['code'])
                    || ! is_string($item['name'] ?? null) || trim($item['name']) === ''
                    || (isset($item['region']) && ! is_string($item['region']))
                    || (isset($item['province']) && ! is_string($item['province']))
                    || isset($places[$item['code']])) {
                    throw new RuntimeException('PSGC returned an invalid or duplicate place.');
                }
                $places[$item['code']] = array_filter([
                    'code' => $item['code'],
                    'name' => self::cleanPlaceName($item['name']),
                    'region' => is_string($item['region'] ?? null) ? self::cleanPlaceName($item['region']) : null,
                    'province' => is_string($item['province'] ?? null) ? self::cleanPlaceName($item['province']) : null,
                ], static fn ($value) => $value !== null);
            }

            return array_values($places);
        });
    }
}
