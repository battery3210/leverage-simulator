<?php

declare(strict_types=1);

namespace App;

use Dotenv\Dotenv;

final class Env
{
    public static function load(string $basePath): void
    {
        $envPath = $basePath . DIRECTORY_SEPARATOR . '.env';

        if (!is_file($envPath)) {
            return;
        }

        Dotenv::createImmutable($basePath)->safeLoad();
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        if ($value === false || $value === null || $value === '') {
            return $default;
        }

        return (string) $value;
    }
}