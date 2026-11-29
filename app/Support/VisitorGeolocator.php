<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class VisitorGeolocator
{
    /**
     * Fill country / city from a free no-key HTTPS lookup.
     * Headers already collected by the caller are kept. Failures return
     * those header values unchanged.
     *
     * @return array{country: ?string, country_code: ?string, city: ?string}
     */
    public function locate(string $ip, ?string $countryCode, ?string $city): array
    {
        $result = [
            'country' => null,
            'country_code' => $countryCode,
            'city' => $city,
        ];

        if ($this->known($countryCode) && $this->known($city)) {
            return $result;
        }

        if (! $this->shouldLookup($ip)) {
            return $result;
        }

        try {
            $data = $this->fetch($ip);
        } catch (\Throwable $e) {
            Log::warning('Visitor geolocation lookup failed.', [
                'message' => $e->getMessage(),
            ]);

            return $result;
        }

        if ($data === null) {
            return $result;
        }

        $lookedUpCode = $this->countryCode($data['country_code'] ?? $data['countryCode'] ?? null);
        $lookedUpCountry = $this->placeName($data['country'] ?? $data['country_name'] ?? null);
        $lookedUpCity = $this->placeName($data['city'] ?? null);

        $result['country_code'] = $result['country_code'] ?: $lookedUpCode;
        $result['country'] = $lookedUpCountry;
        $result['city'] = $result['city'] ?: $lookedUpCity;

        return $result;
    }

    private function shouldLookup(string $ip): bool
    {
        if (! filter_var(config('visitor.geo.enabled'), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        $url = trim((string) config('visitor.geo.url'));

        if ($url === '') {
            return false;
        }

        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetch(string $ip): ?array
    {
        $template = trim((string) config('visitor.geo.url'));
        $encodedIp = rawurlencode($ip);
        $url = str_contains($template, '{ip}')
            ? str_replace('{ip}', $encodedIp, $template)
            : rtrim($template, '/').'/'.$encodedIp;

        $timeout = (float) config('visitor.geo.timeout', 2);
        $timeout = max(0.5, min($timeout, 5.0));

        $response = Http::timeout($timeout)
            ->connectTimeout(min($timeout, 2.0))
            ->acceptJson()
            ->withUserAgent((string) config('app.name', 'Portfolio').'/visitor-notify')
            ->get($url);

        if (! $response->successful()) {
            return null;
        }

        $data = $response->json();

        if (! is_array($data)) {
            return null;
        }

        if (array_key_exists('success', $data) && $data['success'] === false) {
            return null;
        }

        if (($data['status'] ?? null) === 'fail') {
            return null;
        }

        return $data;
    }

    private function known(?string $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }

    private function countryCode(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = strtoupper(trim($value));

        if (! preg_match('/^[A-Z]{2}$/', $value) || in_array($value, ['XX', 'T1'], true)) {
            return null;
        }

        return $value;
    }

    private function placeName(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim(str_replace(["\r", "\n"], '', $value));

        if ($value === '' || mb_strlen($value) > 80) {
            return null;
        }

        return $value;
    }
}
