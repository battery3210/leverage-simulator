<?php

declare(strict_types=1);

namespace App;

use PDO;

final class PriceHistoryRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function getPriceSeries(string $symbol, \DateTimeImmutable $startDate, \DateTimeImmutable $endDate): array
    {
        $this->ensurePriceHistory($symbol, $startDate, $endDate);

        $statement = $this->pdo->prepare(
            'SELECT symbol, price_date, open_price, high_price, low_price, close_price, volume
             FROM price_history
             WHERE symbol = :symbol
               AND price_date BETWEEN :start_date AND :end_date
             ORDER BY price_date ASC'
        );

        $statement->execute([
            'symbol' => $symbol,
            'start_date' => $startDate->format('Y-m-d'),
            'end_date' => $endDate->format('Y-m-d'),
        ]);

        return $statement->fetchAll();
    }

    private function ensurePriceHistory(string $symbol, \DateTimeImmutable $startDate, \DateTimeImmutable $endDate): void
    {
        if (!$this->hasCachedRange($symbol, $startDate, $endDate)) {
            throw new \RuntimeException('指定した symbol と期間の価格データが不足しています。先にCSVを取り込んでください。');
        }
    }

    private function hasCachedRange(string $symbol, \DateTimeImmutable $startDate, \DateTimeImmutable $endDate): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) AS row_count, MIN(price_date) AS min_date, MAX(price_date) AS max_date
             FROM price_history
             WHERE symbol = :symbol
               AND price_date BETWEEN :start_date AND :end_date'
        );

        $statement->execute([
            'symbol' => $symbol,
            'start_date' => $startDate->format('Y-m-d'),
            'end_date' => $endDate->format('Y-m-d'),
        ]);

        $summary = $statement->fetch();

        if ($summary === false || (int) $summary['row_count'] < 2) {
            return false;
        }

        $minDate = new \DateTimeImmutable((string) $summary['min_date']);
        $maxDate = new \DateTimeImmutable((string) $summary['max_date']);
        $minAllowed = $startDate->modify('+7 days');
        $maxAllowed = $endDate->modify('-7 days');

        return $minDate <= $minAllowed && $maxDate >= $maxAllowed;
    }

    /**
     * @param array<int, array<string, int|float|string|null>> $rows
     */
    public function upsertPrices(array $rows): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO price_history (
                symbol,
                price_date,
                open_price,
                high_price,
                low_price,
                close_price,
                volume
             ) VALUES (
                :symbol,
                :price_date,
                :open_price,
                :high_price,
                :low_price,
                :close_price,
                :volume
             )
             ON DUPLICATE KEY UPDATE
                open_price = VALUES(open_price),
                high_price = VALUES(high_price),
                low_price = VALUES(low_price),
                close_price = VALUES(close_price),
                volume = VALUES(volume),
                updated_at = CURRENT_TIMESTAMP'
        );

        foreach ($rows as $row) {
            $statement->execute([
                'symbol' => $row['symbol'],
                'price_date' => $row['price_date'],
                'open_price' => $row['open_price'],
                'high_price' => $row['high_price'],
                'low_price' => $row['low_price'],
                'close_price' => $row['close_price'],
                'volume' => $row['volume'],
            ]);
        }
    }
}