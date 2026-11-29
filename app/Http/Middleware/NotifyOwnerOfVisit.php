<?php

namespace App\Http\Middleware;

use App\Mail\VisitorNotificationMail;
use App\Support\UserAgentParser;
use App\Support\VisitorGeolocator;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpFoundation\Response;

class NotifyOwnerOfVisit
{
    public const SESSION_KEY = 'visitor_owner_notified';

    private const ASSET_EXTENSIONS = [
        'css', 'js', 'map', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'ico',
        'bmp', 'avif', 'woff', 'woff2', 'ttf', 'eot', 'otf', 'mp4', 'webm',
        'mp3', 'pdf', 'xml', 'txt', 'json', 'wasm', 'webmanifest',
    ];

    private const ASSET_PREFIXES = ['assets', 'build', 'storage', 'fonts', 'vendor'];

    public function __construct(private VisitorGeolocator $geolocator) {}

    /**
     * Record that this request should notify the owner.
     * The message is sent from terminate(), after the response is flushed
     * on PHP-FPM and LiteSpeed (fastcgi_finish_request / litespeed_finish_request).
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            if ($snapshot = $this->schedule($request)) {
                $this->keepRunningAfterClientLeaves();
                $request->attributes->set('visitor.notification', $snapshot);
            }
        } catch (\Throwable $e) {
            Log::warning('Visitor notification could not be scheduled.', [
                'message' => $e->getMessage(),
            ]);
        }

        return $next($request);
    }

    /**
     * Send after the response. Never throw into the request lifecycle.
     */
    public function terminate(Request $request, Response $response): void
    {
        $snapshot = $request->attributes->get('visitor.notification');

        if (! is_array($snapshot)) {
            return;
        }

        try {
            $this->keepRunningAfterClientLeaves();
            $this->deliver($this->withLocation($snapshot));
        } catch (\Throwable $e) {
            Log::warning('Visitor notification could not be sent.', [
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function schedule(Request $request): ?array
    {
        if (! $this->enabled() || ! $request->isMethod('GET') || ! $request->hasSession()) {
            return null;
        }

        if ($this->isSkippable($request) || $request->session()->get(self::SESSION_KEY)) {
            return null;
        }

        $snapshot = $this->snapshot($request);

        if (! $this->reserveDailySlot()) {
            return null;
        }

        // Persist before StartSession saves (it saves while unwinding handle(),
        // which is before terminate()). Setting the flag in terminate() is too late.
        $request->session()->put(self::SESSION_KEY, true);

        return $snapshot;
    }

    private function enabled(): bool
    {
        return filter_var(config('visitor.enabled'), FILTER_VALIDATE_BOOLEAN)
            && filter_var($this->recipient(), FILTER_VALIDATE_EMAIL) !== false;
    }

    private function recipient(): string
    {
        return trim((string) config('visitor.to'));
    }

    private function isSkippable(Request $request): bool
    {
        if ($this->isPrefetch($request) || UserAgentParser::isBot($request->userAgent())) {
            return true;
        }

        $path = trim($request->path(), '/');

        $exact = config('visitor.skip_paths', []);
        if (is_array($exact) && in_array($path, $exact, true)) {
            return true;
        }

        foreach (config('visitor.skip_prefixes', []) as $prefix) {
            $prefix = trim((string) $prefix, '/');

            if ($prefix !== '' && ($path === $prefix || str_starts_with($path, $prefix.'/'))) {
                return true;
            }
        }

        return $this->isAsset($path);
    }

    private function isPrefetch(Request $request): bool
    {
        $purpose = strtolower(implode(' ', array_filter([
            $request->headers->get('Sec-Purpose'),
            $request->headers->get('Purpose'),
            $request->headers->get('X-Purpose'),
            $request->headers->get('X-Moz'),
        ])));

        return str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender');
    }

    private function isAsset(string $path): bool
    {
        foreach (self::ASSET_PREFIXES as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return $extension !== '' && in_array($extension, self::ASSET_EXTENSIONS, true);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Request $request): array
    {
        $userAgent = $this->clip($request->userAgent(), 1000) ?? '';
        $parsed = UserAgentParser::parse($userAgent);
        $now = $this->now();
        $path = $request->path();

        return [
            'visited_at' => $now->format('Y-m-d H:i:s'),
            'timezone' => $now->timezoneName,
            'url' => $this->clip($request->fullUrl(), 2000),
            'path' => $path === '/' ? '/' : '/'.$path,
            'referrer' => $this->clip($request->headers->get('referer'), 2000),
            'ip' => $this->clientIp($request),
            'user_agent' => $userAgent !== '' ? $userAgent : null,
            'browser' => $parsed['browser'],
            'os' => $parsed['os'],
            'device' => $parsed['device'],
            'country_code' => $this->headerCountry($request),
            'city' => $this->headerCity($request),
            'utm' => $this->utmParameters($request),
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function withLocation(array $snapshot): array
    {
        $geo = $this->geolocator->locate(
            (string) ($snapshot['ip'] ?? ''),
            isset($snapshot['country_code']) && is_string($snapshot['country_code']) ? $snapshot['country_code'] : null,
            isset($snapshot['city']) && is_string($snapshot['city']) ? $snapshot['city'] : null,
        );

        $snapshot['country_code'] = $geo['country_code'];
        $snapshot['country'] = $geo['country'];
        $snapshot['city'] = $geo['city'];
        $snapshot['location'] = $this->formatLocation($snapshot);

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function formatLocation(array $snapshot): string
    {
        $parts = array_values(array_filter([
            $snapshot['city'] ?? null,
            $snapshot['country'] ?? $snapshot['country_code'] ?? null,
        ], function ($part) {
            return is_string($part) && trim($part) !== '';
        }));

        return $parts === [] ? 'Unknown' : implode(', ', $parts);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function deliver(array $snapshot): void
    {
        $mailer = trim((string) config('visitor.mailer'));
        $name = $mailer !== '' ? $mailer : (string) config('mail.default');

        Mail::mailer($name)
            ->to($this->recipient())
            ->send(new VisitorNotificationMail($snapshot));
    }

    /**
     * Atomic-enough daily counter on the configured cache store.
     * A cache failure is thrown to the caller and treated as "do not send".
     */
    private function reserveDailySlot(): bool
    {
        $cap = (int) config('visitor.daily_cap', 50);

        if ($cap < 1) {
            return false;
        }

        $now = $this->now();
        $key = 'visitor-notify:'.$now->toDateString();
        $current = (int) Cache::get($key, 0);

        if ($current >= $cap) {
            return false;
        }

        Cache::add($key, 0, $now->copy()->endOfDay());
        $count = Cache::increment($key);

        return $count !== false && (int) $count <= $cap;
    }

    private function now(): \Illuminate\Support\Carbon
    {
        $timezone = trim((string) config('visitor.timezone', 'Asia/Riyadh'));

        if ($timezone === '') {
            $timezone = 'Asia/Riyadh';
        }

        try {
            return now($timezone);
        } catch (\Throwable $e) {
            Log::warning('Visitor notification timezone is invalid.', [
                'timezone' => $timezone,
                'message' => $e->getMessage(),
            ]);

            return now('Asia/Riyadh');
        }
    }

    private function clientIp(Request $request): string
    {
        $cloudflareIp = trim((string) $request->headers->get('CF-Connecting-IP'));
        $cloudflareRay = trim((string) $request->headers->get('CF-Ray'));

        // Cloudflare sets both. Prefer that IP when the ray header is present
        // so a bare spoofed CF-Connecting-IP is not trusted on its own.
        if ($cloudflareRay !== '' && filter_var($cloudflareIp, FILTER_VALIDATE_IP)) {
            return $cloudflareIp;
        }

        $ip = (string) $request->ip();

        return $ip !== '' ? $ip : 'unknown';
    }

    private function headerCountry(Request $request): ?string
    {
        foreach (['CF-IPCountry', 'CloudFront-Viewer-Country', 'X-Country-Code'] as $header) {
            $value = strtoupper(trim((string) $request->headers->get($header, '')));

            if (preg_match('/^[A-Z]{2}$/', $value) && ! in_array($value, ['XX', 'T1'], true)) {
                return $value;
            }
        }

        return null;
    }

    private function headerCity(Request $request): ?string
    {
        foreach (['CF-IPCity', 'CloudFront-Viewer-City'] as $header) {
            $value = trim(urldecode((string) $request->headers->get($header, '')));
            $value = str_replace(["\r", "\n"], '', $value);

            if ($value !== '' && mb_strlen($value) <= 80) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function utmParameters(Request $request): array
    {
        $utm = [];

        foreach ($request->query() as $key => $value) {
            if (! is_string($key) || ! preg_match('/^utm_[a-z0-9_]+$/i', $key)) {
                continue;
            }

            if (! is_scalar($value)) {
                continue;
            }

            $clipped = $this->clip((string) $value, 200);

            if ($clipped === null) {
                continue;
            }

            $utm[$key] = $clipped;

            if (count($utm) >= 8) {
                break;
            }
        }

        return $utm;
    }

    private function clip(mixed $value, int $limit): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $limit);
    }

    private function keepRunningAfterClientLeaves(): void
    {
        if (function_exists('ignore_user_abort')) {
            ignore_user_abort(true);
        }
    }
}
