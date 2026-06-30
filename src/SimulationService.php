<?php

declare(strict_types=1);

namespace App;

use PDO;

final class SimulationService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly PriceHistoryRepository $priceHistoryRepository,
        private readonly MetricsService $metricsService,
    ) {
    }

    /**
     * @param array<int, array{name:string, leverage_multiplier:float, investment_amount:float, cash_amount:float}> $scenarios
     * @return array<string, mixed>
     */
    public function run(string $name, string $startDate, string $endDate, string $baseSymbol, array $scenarios): array
    {
        $start = new \DateTimeImmutable($startDate);
        $end = new \DateTimeImmutable($endDate);

        if ($end < $start) {
            throw new \InvalidArgumentException('終了日は開始日以降にしてください。');
        }

        $prices = $this->priceHistoryRepository->getPriceSeries($baseSymbol, $start, $end);

        if (count($prices) < 2) {
            throw new \RuntimeException('シミュレーションに必要な営業日データが不足しています。期間を広げるか、別の日付を指定してください。');
        }

        $firstPriceDate = (string) $prices[0]['price_date'];
        $lastPriceDate = (string) $prices[array_key_last($prices)]['price_date'];

        $this->pdo->beginTransaction();

        try {
            $simulationId = $this->insertSimulation($name, $startDate, $endDate, $baseSymbol);
            $scenarioPayloads = [];

            foreach ($scenarios as $scenario) {
                $scenarioId = $this->insertScenario($simulationId, $scenario);
                $resultRows = $this->buildScenarioResults($simulationId, $scenarioId, $scenario, $prices);
                $this->insertResults($resultRows);

                $scenarioPayloads[] = [
                    'id' => $scenarioId,
                    'name' => $scenario['name'],
                    'leverage_multiplier' => $scenario['leverage_multiplier'],
                    'investment_amount' => round($scenario['investment_amount'], 2),
                    'cash_amount' => round($scenario['cash_amount'], 2),
                    'metrics' => $this->metricsService->calculate($resultRows),
                    'results' => $resultRows,
                ];
            }

            $this->pdo->commit();
        } catch (\Throwable $throwable) {
            $this->pdo->rollBack();
            throw $throwable;
        }

        return [
            'simulation' => [
                'id' => $simulationId,
                'name' => $name,
                'base_symbol' => $baseSymbol,
                'requested_start_date' => $startDate,
                'requested_end_date' => $endDate,
                'actual_start_date' => $firstPriceDate,
                'actual_end_date' => $lastPriceDate,
            ],
            'scenarios' => $scenarioPayloads,
            'dates' => array_map(static fn (array $row): string => (string) $row['price_date'], $prices),
        ];
    }

    private function insertSimulation(string $name, string $startDate, string $endDate, string $baseSymbol): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO simulations (name, start_date, end_date, base_symbol)
             VALUES (:name, :start_date, :end_date, :base_symbol)'
        );

        $statement->execute([
            'name' => $name,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'base_symbol' => $baseSymbol,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array{name:string, leverage_multiplier:float, investment_amount:float, cash_amount:float} $scenario
     */
    private function insertScenario(int $simulationId, array $scenario): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO simulation_scenarios (
                simulation_id,
                name,
                leverage_multiplier,
                investment_amount,
                cash_amount
             ) VALUES (
                :simulation_id,
                :name,
                :leverage_multiplier,
                :investment_amount,
                :cash_amount
             )'
        );

        $statement->execute([
            'simulation_id' => $simulationId,
            'name' => $scenario['name'],
            'leverage_multiplier' => $scenario['leverage_multiplier'],
            'investment_amount' => round($scenario['investment_amount'], 2),
            'cash_amount' => round($scenario['cash_amount'], 2),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array{name:string, leverage_multiplier:float, investment_amount:float, cash_amount:float} $scenario
     * @param array<int, array<string, string>> $prices
     * @return array<int, array<string, float|int|string|null>>
     */
    private function buildScenarioResults(int $simulationId, int $scenarioId, array $scenario, array $prices): array
    {
        $rows = [];
        $leverage = (float) $scenario['leverage_multiplier'];
        $assetValue = (float) $scenario['investment_amount'];
        $cashValue = (float) $scenario['cash_amount'];
        $peakValue = $assetValue + $cashValue;
        $previousClose = null;

        foreach ($prices as $index => $price) {
            $closePrice = (float) $price['close_price'];
            $dailyReturn = null;

            if ($index > 0 && $previousClose !== null && $previousClose > 0.0) {
                $dailyReturn = ($closePrice / $previousClose) - 1.0;
                $assetValue = max(0.0, $assetValue * (1.0 + ($dailyReturn * $leverage)));
            }

            $totalValue = $assetValue + $cashValue;

            if ($totalValue > $peakValue) {
                $peakValue = $totalValue;
            }

            $drawdown = $peakValue > 0.0 ? ($totalValue / $peakValue) - 1.0 : 0.0;

            $rows[] = [
                'simulation_id' => $simulationId,
                'scenario_id' => $scenarioId,
                'result_date' => $price['price_date'],
                'asset_value' => round($assetValue, 2),
                'cash_value' => round($cashValue, 2),
                'total_value' => round($totalValue, 2),
                'daily_return' => $dailyReturn,
                'drawdown' => $drawdown,
            ];

            $previousClose = $closePrice;
        }

        return $rows;
    }

    /**
     * @param array<int, array<string, float|int|string|null>> $rows
     */
    private function insertResults(array $rows): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO simulation_results (
                simulation_id,
                scenario_id,
                result_date,
                asset_value,
                cash_value,
                total_value,
                daily_return,
                drawdown
             ) VALUES (
                :simulation_id,
                :scenario_id,
                :result_date,
                :asset_value,
                :cash_value,
                :total_value,
                :daily_return,
                :drawdown
             )'
        );

        foreach ($rows as $row) {
            $statement->execute([
                'simulation_id' => $row['simulation_id'],
                'scenario_id' => $row['scenario_id'],
                'result_date' => $row['result_date'],
                'asset_value' => $row['asset_value'],
                'cash_value' => $row['cash_value'],
                'total_value' => $row['total_value'],
                'daily_return' => $row['daily_return'],
                'drawdown' => $row['drawdown'],
            ]);
        }
    }
}