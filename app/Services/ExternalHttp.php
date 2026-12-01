<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ExternalHttp
{
    private ?float $deadline = null;

    /**
     * Share an outbound time budget across the location and weather services.
     */
    public function get(string $url, array $query = []): Response
    {
        $this->deadline ??= microtime(true) + 14;
        $caBundle = self::resolveCaBundle();
        $options = $caBundle !== null ? ['verify' => $caBundle] : [];

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $remaining = $this->deadline - microtime(true);
            if ($remaining < 0.25) {
                throw new RuntimeException('The weather and location service time budget expired.');
            }
            try {
                $response = Http::acceptJson()
                    ->withOptions($options)
                    ->connectTimeout(min(2, $remaining))
                    ->timeout(min(4, $remaining))
                    ->get($url, $query);
            } catch (ConnectionException) {
                if ($attempt === 2) {
                    throw new RuntimeException('Could not connect to the forecast or location provider.');
                }
                continue;
            }

            if ($response->successful()) {
                return $response;
            }
            if ($attempt === 2 || ! in_array($response->status(), [502, 503, 504], true)
                || $response->header('Retry-After') !== '') {
                throw new RuntimeException('A forecast or location provider returned HTTP '.$response->status().'.');
            }
            usleep(100_000);
        }

        throw new RuntimeException('The forecast or location request could not be completed.');
    }

    private static function resolveCaBundle(): ?string
    {
        $configured = config('services.http.ca_bundle');
        if (is_string($configured) && $configured !== '' && is_file($configured)) {
            return $configured;
        }

        foreach (['curl.cainfo', 'openssl.cafile'] as $setting) {
            $value = ini_get($setting);
            if (is_string($value) && $value !== '' && is_file($value)) {
                return null;
            }
        }

        if (PHP_OS_FAMILY !== 'Windows') {
            return null;
        }

        $phpDir = dirname(PHP_BINARY);
        $candidates = [
            $phpDir.DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'cacert.pem',
            $phpDir.DIRECTORY_SEPARATOR.'cacert.pem',
            'C:\\Program Files\\Git\\mingw64\\etc\\ssl\\certs\\ca-bundle.crt',
            'C:\\Program Files\\Git\\usr\\ssl\\certs\\ca-bundle.crt',
            'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt',
            'C:\\xampp\\php\\extras\\ssl\\cacert.pem',
            'C:\\xampp\\perl\\vendor\\lib\\Mozilla\\CA\\cacert.pem',
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
