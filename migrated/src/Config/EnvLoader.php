<?php

declare(strict_types=1);

namespace MedCare\Config;

/**
 * Minimal .env reader so the app runs outside Docker (e.g. `php -S` on a developer PC).
 *
 * - Variables that already exist in the real environment (Docker env_file, Apache PassEnv)
 *   are never overridden.
 * - Supports KEY=value, export KEY=value, "quoted" / 'quoted' values and trailing " # comments".
 * - Values are never echoed or logged.
 */
final class EnvLoader
{
    /**
     * @return array<string, string> The variables that were loaded from the file.
     */
    public static function load(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return [];
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return [];
        }

        $loaded = [];
        foreach ($lines as $line) {
            $parsed = self::parseLine($line);
            if ($parsed === null) {
                continue;
            }

            [$key, $value] = $parsed;
            if (getenv($key) !== false) {
                continue;
            }

            putenv($key . '=' . $value);
            $_ENV[$key]    = $value;
            $_SERVER[$key] = $value;
            $loaded[$key]  = $value;
        }

        return $loaded;
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    public static function parseLine(string $line): ?array
    {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            return null;
        }
        if (str_starts_with($line, 'export ')) {
            $line = ltrim(substr($line, 7));
        }

        $pos = strpos($line, '=');
        if ($pos === false) {
            return null;
        }

        $key = trim(substr($line, 0, $pos));
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) !== 1) {
            return null;
        }

        $value  = trim(substr($line, $pos + 1));
        $length = strlen($value);
        if ($length >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[$length - 1] === $value[0]) {
            $value = substr($value, 1, -1);
        } else {
            $commentPos = strpos($value, ' #');
            if ($commentPos !== false) {
                $value = rtrim(substr($value, 0, $commentPos));
            }
        }

        return [$key, $value];
    }
}
