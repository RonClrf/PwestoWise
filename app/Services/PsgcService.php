<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use RuntimeException;

class PsgcService
{
    public function provinces(): array
    {
        return $this->getList('provinces', 'psgc:v2:provinces');
    }

    public function citiesForProvince(string $provinceCode): array
    {
        // Validate parenthood before querying nested PSGC data.
        if (!$this->findByCode($this->provinces(), $provinceCode)) {
            throw new \InvalidArgumentException('The selected province is not on the PSGC list.');
        }

        return $this->getList(
            'provinces/'.rawurlencode($provinceCode).'/cities-municipalities',
            'psgc:v2:province:'.$provinceCode.':cities'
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
            $response = ExternalHttp::client()->get($url);
            $response->throw();
            $payload = $response->json();

            if (!is_array($payload)) {
                throw new RuntimeException('PSGC returned an unexpected place list.');
            }

            // PSGC Cloud v2 collections are arrays; this also supports a data wrapper.
            $items = array_is_list($payload) ? $payload : ($payload['data'] ?? null);
            if (!is_array($items) || !array_is_list($items)) {
                throw new RuntimeException('PSGC returned an unexpected place list.');
            }

            $valid = array_values(array_filter($items, fn ($item) => is_array($item)
                && isset($item['code'], $item['name'])));

            return array_map(static function (array $item): array {
                $item['name'] = self::cleanPlaceName((string) $item['name']);
                return $item;
            }, $valid);
        });
    }
}
