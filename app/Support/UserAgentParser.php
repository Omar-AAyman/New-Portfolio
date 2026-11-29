<?php

namespace App\Support;

class UserAgentParser
{
    /**
     * Best-effort browser / OS / device labels. Not a full UA database.
     *
     * @return array{browser: string, os: string, device: string}
     */
    public static function parse(?string $userAgent): array
    {
        $ua = trim((string) $userAgent);

        return [
            'browser' => self::browser($ua),
            'os' => self::os($ua),
            'device' => self::device($ua),
        ];
    }

    /**
     * Obvious crawlers, preview fetchers, and non-browser clients.
     * Empty user agents are treated as non-browsers.
     * "CUBOT" (a phone brand) is not treated as a bot.
     */
    public static function isBot(?string $userAgent): bool
    {
        $ua = trim((string) $userAgent);

        if ($ua === '') {
            return true;
        }

        return preg_match(
            '/(?:(?<!cu)bot\b|crawler|spider|slurp|crawling|headless|phantomjs|selenium|puppeteer|playwright|lighthouse|pagespeed|gtmetrix|pingdom|uptimerobot|statuscake|curl\/|wget\/|python-requests|go-http-client|libwww|scrapy|facebookexternalhit|embedly|whatsapp|telegrambot|slackbot|discordbot|petalbot|ahrefs|semrush|mj12bot|dotbot|bytespider|gptbot|claudebot|ccbot|applebot)/i',
            $ua
        ) === 1;
    }

    private static function browser(string $ua): string
    {
        return match (true) {
            self::matches($ua, '/Edg(?:e|A|iOS)?\//i') => 'Edge',
            self::matches($ua, '/OPR\/|Opera/i') => 'Opera',
            self::matches($ua, '/SamsungBrowser/i') => 'Samsung Internet',
            self::matches($ua, '/Chrome\/|CriOS/i') => 'Chrome',
            self::matches($ua, '/Firefox\/|FxiOS/i') => 'Firefox',
            self::matches($ua, '/Safari\//i') => 'Safari',
            self::matches($ua, '/MSIE|Trident/i') => 'Internet Explorer',
            default => 'Unknown',
        };
    }

    private static function os(string $ua): string
    {
        return match (true) {
            self::matches($ua, '/Windows NT/i') => 'Windows',
            self::matches($ua, '/iPhone|iPad|iPod/i') => 'iOS',
            self::matches($ua, '/Mac OS X|Macintosh/i') => 'macOS',
            self::matches($ua, '/Android/i') => 'Android',
            self::matches($ua, '/CrOS/i') => 'ChromeOS',
            self::matches($ua, '/Linux/i') => 'Linux',
            default => 'Unknown',
        };
    }

    private static function device(string $ua): string
    {
        if (self::matches($ua, '/iPad|Tablet|PlayBook|Silk/i')) {
            return 'Tablet';
        }

        if (self::matches($ua, '/Mobile|iPhone|iPod|webOS|BlackBerry|IEMobile|Opera Mini/i')) {
            return 'Mobile';
        }

        if (self::matches($ua, '/Android/i')) {
            return 'Tablet';
        }

        return 'Desktop';
    }

    private static function matches(string $ua, string $pattern): bool
    {
        return $ua !== '' && preg_match($pattern, $ua) === 1;
    }
}
