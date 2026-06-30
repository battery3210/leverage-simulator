<?php

declare(strict_types=1);

namespace App;

final class MetricsService
{
    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<string, float|int|string|null>
     */
    public function calculate(array $rows): array
    {
        if ($rows === []) {
            throw new \RuntimeException('指標計算対象のデータがありません。');
        }

        $first = $rows[0];
        $last = $rows[array_key_last($rows)];
        $initialValue = (float) $first['total_value'];
        $finalValue = (float) $last['total_value'];
        $profitLoss = $finalValue - $initialValue;
        $returnRate = $initialValue > 0.0 ? ($finalValue / $initialValue) - 1.0 : 0.0;
        $maxDrawdown = 0.0;
        $peakValue = -INF;
        $peakDate = (string) $first['result_date'];
        $drawdownStartDate = null;
        $longestDrawdownDays = 0;
        $longestDrawdownStart = null;
        $longestDrawdownEnd = null;

        foreach ($rows as $row) {
            $totalValue = (float) $row['total_value'];
            $drawdown = (float) $row['drawdown'];

            if ($drawdown < $maxDrawdown) {
                $maxDrawdown = $drawdown;
            }

            if ($totalValue >= $peakValue) {
                if ($drawdownStartDate !== null) {
                    $duration = $this->daysBetween($drawdownStartDate, (string) $row['result_date']);

                    if ($duration > $longestDrawdownDays) {
                        $longestDrawdownDays = $duration;
                        $longestDrawdownStart = $drawdownStartDate;
                        $longestDrawdownEnd = (string) $row['result_date'];
                    }
                }

                $peakValue = $totalValue;
                $peakDate = (string) $row['result_date'];
                $drawdownStartDate = null;
                continue;
            }

            if ($drawdownStartDate === null) {
                $drawdownStartDate = $peakDate;
            }
        }

        if ($drawdownStartDate !== null) {
            $duration = $this->daysBetween($drawdownStartDate, (string) $last['result_date']);

            if ($duration > $longestDrawdownDays) {
                $longestDrawdownDays = $duration;
                $longestDrawdownStart = $drawdownStartDate;
                $longestDrawdownEnd = (string) $last['result_date'];
            }
        }

        $simulationDays = max(1, $this->daysBetween((string) $first['result_date'], (string) $last['result_date']));
        $annualizedReturn = $initialValue > 0.0 && $finalValue > 0.0
            ? pow($finalValue / $initialValue, 365 / $simulationDays) - 1.0
            : 0.0;

        return [
            'initial_value' => round($initialValue, 2),
            'final_value' => round($finalValue, 2),
            'profit_loss' => round($profitLoss, 2),
            'return_rate' => $returnRate,
            'max_drawdown' => $maxDrawdown,
            'drawdown_period_days' => $longestDrawdownDays,
            'drawdown_period_start' => $longestDrawdownStart,
            'drawdown_period_end' => $longestDrawdownEnd,
            'annualized_return' => $annualizedReturn,
        ];
    }

    private function daysBetween(string $startDate, string $endDate): int
    {
        $start = new \DateTimeImmutable($startDate);
        $end = new \DateTimeImmutable($endDate);

        return (int) $start->diff($end)->days;
    }
}