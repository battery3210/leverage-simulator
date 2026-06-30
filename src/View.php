<?php

declare(strict_types=1);

namespace App;

final class View
{
    public static function escape(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    public static function money(float $value): string
    {
        return number_format($value, 2);
    }

    public static function percent(float $value): string
    {
        return number_format($value * 100, 2) . '%';
    }

    /**
     * @param mixed $value
     */
    public static function json(mixed $value): string
    {
        return (string) json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}