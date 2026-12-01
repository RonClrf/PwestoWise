<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class ExternalHttp
{
    /**
     * Build a JSON HTTP client with TLS verification enabled, falling back to
     * standard system CA bundles on Windows when php.ini leaves curl.cainfo unset.
     */
    public static function client(int $timeout = 8): PendingRequest
    {
        $request = Http::acceptJson()->timeout($timeout);
        $caBundle = self::resolveCaBundle();

        return $caBundle !== null
            ? $request->withOptions(['verify' => $caBundle])
            : $request;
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
