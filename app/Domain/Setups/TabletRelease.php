<?php

namespace App\Domain\Setups;

/**
 * Releases van de Playscope-tablet-app (Android) die PlayDrive uitdeelt aan de tablets.
 *
 * Gebouwd en gepubliceerd door deploy/release-tablet.sh in de repo playscope-tablet
 * (Playmix Ops → Playscope Tablet → Uitrollen), in storage/app/playscope-tablet:
 *   releases/<versie>/PlayscopeTablet.apk   ondertekend met de vaste releasesleutel van de server
 *   releases/<versie>/manifest.json         version, version_code, commit, sha256, size, built_at
 *   current.json                            manifest van de actieve release
 *
 * Een tablet krijgt de actieve release mee met de heartbeat (`update`) zodra zijn versie
 * verschilt, en installeert hem zelf (stil, als Device Owner) op een rustig moment.
 * Android installeert nooit een lagere version_code: terugdraaien = een nieuwe build.
 *
 * Downloaden: hard link in storage/app/public/playscope-tablet/<versie>/ zodat nginx hem
 * rechtstreeks geeft (zie PlayscopeRelease); anders via PHP.
 */
final class TabletRelease
{
    public const FILE = 'PlayscopeTablet.apk';

    public static function dir(): string
    {
        return storage_path('app/playscope-tablet');
    }

    /** Manifest van de actieve release, of null. */
    public static function current(): ?array
    {
        $file = self::dir() . '/current.json';
        if (! is_file($file)) {
            return null;
        }
        $m = json_decode((string) file_get_contents($file), true);

        return is_array($m) && isset($m['version'], $m['version_code'], $m['sha256']) && self::isVersion($m['version']) ? $m : null;
    }

    public static function isVersion(string $version): bool
    {
        return (bool) preg_match('/^\d+\.\d+\.\d+$/', $version);
    }

    public static function file(string $version): ?string
    {
        if (! self::isVersion($version)) {
            return null;
        }
        $file = self::dir() . "/releases/{$version}/" . self::FILE;

        return is_file($file) ? $file : null;
    }

    public static function staticUrl(string $version): ?string
    {
        if (! self::isVersion($version)) {
            return null;
        }
        $rel = "playscope-tablet/{$version}/" . self::FILE;

        return is_file(public_path("storage/{$rel}")) ? url("/storage/{$rel}") : null;
    }

    public static function fileName(string $version): string
    {
        return "PlayscopeTablet-{$version}.apk";
    }

    public static function downloadUrl(string $version): string
    {
        return url("/api/playscope-tablet/download/{$version}");
    }

    /** Wat de tablet te zien krijgt: de actieve release, enkel als die verschilt van wat hij draait. */
    public static function updateFor(?string $installed): ?array
    {
        $current = self::current();
        if (! $current || $installed === $current['version'] || ! self::file($current['version'])) {
            return null;
        }

        return self::publicArray($current);
    }

    public static function publicArray(array $m): array
    {
        return [
            'version'      => $m['version'],
            'version_code' => (int) $m['version_code'],
            'url'          => self::downloadUrl($m['version']),
            'sha256'       => $m['sha256'],
            'size'         => (int) ($m['size'] ?? 0),
            'built_at'     => $m['built_at'] ?? null,
        ];
    }
}
