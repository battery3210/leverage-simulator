<?php

declare(strict_types=1);

namespace App;

interface PriceProviderInterface
{
    /**
     * @return array<int, array<string, int|float|string|null>>
     */
    public function getDailyPrices(string $symbol, \DateTimeImmutable $startDate, \DateTimeImmutable $endDate): array;
}