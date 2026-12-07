<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Reads browser, operating system and device type from a User-Agent header, for the Active
 * sessions list. Best effort: the header is sent by the client and can be anything.
 */
final class UserAgentInfo
{
    /** Checked in order: Edge and Opera also say "Chrome", Chrome also says "Safari". */
    private const BROWSERS = [
        'Edge' => '/\bEdg(?:e|A|iOS)?\//',
        'Opera' => '/\b(?:OPR|Opera)\//',
        'Samsung Internet' => '/\bSamsungBrowser\//',
        'Firefox' => '/\b(?:Firefox|FxiOS)\//',
        'Chrome' => '/\b(?:Chrome|CriOS)\//',
        'Safari' => '/\bVersion\/[\d.]+.*\bSafari\//',
    ];

    private const SYSTEMS = [
        'iOS' => '/\b(?:iPhone|iPad|iPod)\b/',
        'Android' => '/\bAndroid\b/',
        'Windows' => '/\bWindows\b/',
        'macOS' => '/\bMac OS X\b/',
        'ChromeOS' => '/\bCrOS\b/',
        'Linux' => '/\bLinux\b/',
    ];

    /**
     * @return array{browser: string|null, os: string|null, device: 'desktop'|'mobile'|'tablet'}
     */
    public static function parse(?string $userAgent): array
    {
        $ua = (string) $userAgent;

        return [
            'browser' => self::first(self::BROWSERS, $ua),
            'os' => self::first(self::SYSTEMS, $ua),
            'device' => self::device($ua),
        ];
    }

    /**
     * @param  array<string, string>  $patterns
     */
    private static function first(array $patterns, string $ua): ?string
    {
        foreach ($patterns as $name => $pattern) {
            if (preg_match($pattern, $ua) === 1) {
                return $name;
            }
        }

        return null;
    }

    /**
     * @return 'desktop'|'mobile'|'tablet'
     */
    private static function device(string $ua): string
    {
        if (preg_match('/\biPad\b|\bTablet\b|Android(?!.*\bMobile\b)/', $ua) === 1) {
            return 'tablet';
        }

        return preg_match('/\bMobile\b|\biPhone\b|\biPod\b/', $ua) === 1 ? 'mobile' : 'desktop';
    }
}
