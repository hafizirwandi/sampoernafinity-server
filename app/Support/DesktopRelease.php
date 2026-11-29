<?php

namespace App\Support;

/**
 * Reads the latest desktop release per platform straight from the manifests
 * electron-builder generates (latest.yml, latest-mac.yml, latest-linux.yml),
 * so the landing page, the /download redirects and the auto-updater can never
 * disagree about which build is current.
 */
class DesktopRelease
{
    public const PLATFORMS = ['windows', 'macos', 'linux'];

    private const MANIFESTS = [
        'windows' => 'latest.yml',
        'macos' => 'latest-mac.yml',
        'linux' => 'latest-linux.yml',
    ];

    /** Downloadable file per platform variant, matched by file name. The first one is the default. */
    private const VARIANTS = [
        'windows' => ['exe' => '/\.exe$/i'],
        'macos' => ['intel' => '/-x64\.dmg$/i', 'apple' => '/-arm64\.dmg$/i'],
        'linux' => ['appimage' => '/\.AppImage$/i', 'deb' => '/\.deb$/i'],
    ];

    /**
     * @return array{platform: string, version: string, file: string, url: string, size: int|null, released_at: string|null, files: array<string, array{file: string, url: string, size: int|null}>}|null
     */
    public static function latest(string $platform = 'windows'): ?array
    {
        if (! isset(self::MANIFESTS[$platform])) {
            return null;
        }

        $folder = trim(config('desktop.release_path'), '/');
        $manifest = public_path($folder.'/'.self::MANIFESTS[$platform]);

        if (! is_file($manifest)) {
            return null;
        }

        $yaml = (string) file_get_contents($manifest);

        // The manifests are small, fixed-shape files; only a few keys are
        // needed here, so line matches avoid pulling in a YAML parser.
        $version = self::topLevelValue($yaml, 'version');
        if (! $version) {
            return null;
        }

        preg_match_all('/^\s*-\s*url:\s*[\'"]?([^\'"\r\n]+?)[\'"]?\s*$/m', $yaml, $matches);
        $names = array_unique(array_filter([...$matches[1], self::topLevelValue($yaml, 'path')]));

        $files = [];
        foreach (self::VARIANTS[$platform] as $variant => $pattern) {
            foreach ($names as $name) {
                $path = public_path($folder.'/'.$name);
                if (preg_match($pattern, $name) && is_file($path)) {
                    $files[$variant] = [
                        'file' => $name,
                        'url' => asset($folder.'/'.rawurlencode($name)),
                        'size' => filesize($path) ?: null,
                    ];
                    break;
                }
            }
        }

        if (! $files) {
            return null;
        }

        $default = reset($files);

        return [
            'platform' => $platform,
            'version' => $version,
            'file' => $default['file'],
            'url' => $default['url'],
            'size' => $default['size'],
            'released_at' => self::topLevelValue($yaml, 'releaseDate'),
            'files' => $files,
        ];
    }

    /**
     * @return array<string, array|null> platform => latest() result
     */
    public static function all(): array
    {
        return collect(self::PLATFORMS)->mapWithKeys(fn ($p) => [$p => self::latest($p)])->all();
    }

    /** Best-guess platform from a User-Agent string (for highlighting the right download). */
    public static function detectPlatform(?string $userAgent): string
    {
        $ua = strtolower((string) $userAgent);

        return match (true) {
            str_contains($ua, 'mac os') || str_contains($ua, 'macintosh') => 'macos',
            str_contains($ua, 'linux') && ! str_contains($ua, 'android') => 'linux',
            default => 'windows',
        };
    }

    public static function minVersion(): ?string
    {
        return config('desktop.min_version') ?: null;
    }

    /**
     * True when the given app version is below the configured minimum.
     */
    public static function isUnsupported(string $version): bool
    {
        $min = self::minVersion();

        return $min !== null && version_compare(self::normalize($version), self::normalize($min), '<');
    }

    private static function topLevelValue(string $yaml, string $key): ?string
    {
        if (! preg_match('/^'.preg_quote($key, '/').':\s*[\'"]?([^\'"\r\n]+?)[\'"]?\s*$/m', $yaml, $match)) {
            return null;
        }

        return $match[1];
    }

    // Strip a leading "v" and any pre-release suffix so "v1.2.0-beta.1"
    // compares as 1.2.0.
    private static function normalize(string $version): string
    {
        return preg_replace('/[-+].*$/', '', ltrim(trim($version), 'vV'));
    }
}
