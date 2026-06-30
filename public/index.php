<?php

declare(strict_types=1);

use App\CsvPriceImporter;
use App\Database;
use App\Env;
use App\MetricsService;
use App\PriceHistoryRepository;
use App\SimulationService;
use App\View;

require dirname(__DIR__) . '/vendor/autoload.php';

$basePath = dirname(__DIR__);
Env::load($basePath);

$defaultStartDate = (new DateTimeImmutable('-5 years'))->format('Y-m-d');
$defaultEndDate = (new DateTimeImmutable('today'))->format('Y-m-d');

$form = [
    'name' => 'QQQとレバレッジ比較',
    'start_date' => $defaultStartDate,
    'end_date' => $defaultEndDate,
    'base_symbol' => 'QQQ',
    'currency' => 'USD',
    'scenarios' => [
        [
            'name' => 'QQQに20,000ドル投資',
            'leverage_multiplier' => '1',
            'investment_amount' => '20000',
            'cash_amount' => '0',
        ],
        [
            'name' => '2倍に10,000ドル + 現金10,000ドル',
            'leverage_multiplier' => '2',
            'investment_amount' => '10000',
            'cash_amount' => '10000',
        ],
        [
            'name' => '3倍に6,667ドル + 現金13,333ドル',
            'leverage_multiplier' => '3',
            'investment_amount' => '6667',
            'cash_amount' => '13333',
        ],
    ],
];

$result = null;
$errorMessage = null;
$successMessage = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $form['name'] = trim((string) ($_POST['name'] ?? ''));
        $form['start_date'] = trim((string) ($_POST['start_date'] ?? ''));
        $form['end_date'] = trim((string) ($_POST['end_date'] ?? ''));
        $form['base_symbol'] = strtoupper(trim((string) ($_POST['base_symbol'] ?? 'QQQ')));
        $form['currency'] = trim((string) ($_POST['currency'] ?? 'USD'));
        $action = (string) ($_POST['action'] ?? 'run_simulation');
        $submittedScenarios = $_POST['scenarios'] ?? [];
        $scenarios = [];

        foreach ($submittedScenarios as $index => $scenarioRow) {
            $scenarioName = trim((string) ($scenarioRow['name'] ?? ''));
            $investmentAmount = (float) ($scenarioRow['investment_amount'] ?? 0);
            $cashAmount = (float) ($scenarioRow['cash_amount'] ?? 0);
            $leverageMultiplier = (float) ($scenarioRow['leverage_multiplier'] ?? 1);

            $form['scenarios'][$index] = [
                'name' => $scenarioName,
                'leverage_multiplier' => (string) $leverageMultiplier,
                'investment_amount' => (string) ($scenarioRow['investment_amount'] ?? '0'),
                'cash_amount' => (string) ($scenarioRow['cash_amount'] ?? '0'),
            ];

            if ($scenarioName === '' || ($investmentAmount <= 0 && $cashAmount <= 0)) {
                continue;
            }

            if (!in_array($leverageMultiplier, [1.0, 2.0, 3.0], true)) {
                throw new InvalidArgumentException('レバレッジ倍率は 1 / 2 / 3 のいずれかを指定してください。');
            }

            $scenarios[] = [
                'name' => $scenarioName,
                'leverage_multiplier' => $leverageMultiplier,
                'investment_amount' => $investmentAmount,
                'cash_amount' => $cashAmount,
            ];
        }

        $pdo = Database::connect();
        $repository = new PriceHistoryRepository($pdo);

        if ($action === 'upload_csv') {
            if ($form['base_symbol'] === '') {
                throw new InvalidArgumentException('CSV取込用の symbol を入力してください。');
            }

            if (!isset($_FILES['price_csv']) || (int) ($_FILES['price_csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException('CSVファイルを選択してください。');
            }

            $importer = new CsvPriceImporter($repository);
            $importResult = $importer->import($form['base_symbol'], (string) $_FILES['price_csv']['tmp_name']);
            $successMessage = sprintf('%s の価格データを %d 件取り込みました。', $importResult['symbol'], $importResult['imported_count']);
        }

        if ($action === 'run_simulation') {
            if ($form['name'] === '') {
                throw new InvalidArgumentException('比較パターン名を入力してください。');
            }

            if (count($scenarios) === 0) {
                throw new InvalidArgumentException('少なくとも1件は有効な比較パターンを入力してください。');
            }

            if ($form['base_symbol'] === '') {
                throw new InvalidArgumentException('symbol を入力してください。');
            }

            $service = new SimulationService($pdo, $repository, new MetricsService());

            $result = $service->run(
                $form['name'],
                $form['start_date'],
                $form['end_date'],
                $form['base_symbol'],
                $scenarios,
            );
        }
    } catch (Throwable $throwable) {
        $errorMessage = $throwable->getMessage();
    }
}

$chartLabels = $result['dates'] ?? [];
$chartDatasets = [];
$tableRows = [];

if ($result !== null) {
    foreach ($result['scenarios'] as $scenario) {
        $chartDatasets[] = [
            'label' => $scenario['name'],
            'data' => array_map(
                static fn (array $row): float => (float) $row['total_value'],
                $scenario['results']
            ),
        ];
    }

    foreach ($chartLabels as $index => $label) {
        $tableRow = ['result_date' => $label];

        foreach ($result['scenarios'] as $scenario) {
            $tableRow['scenario_' . $scenario['id']] = $scenario['results'][$index]['total_value'];
        }

        $tableRows[] = $tableRow;
    }
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>レバレッジ投資比較シミュレーター</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
<div class="container">
    <header class="panel hero-panel">
        <div class="hero-copy">
            <span class="eyebrow">NASDAQ / LEVERAGE / SIMULATION</span>
            <h1>レバレッジ投資比較シミュレーター</h1>
            <p>QQQ の日次リターンから 1倍・2倍・3倍の理論値を計算し、現金保有を含む比較を行うMVPです。</p>
        </div>
    </header>

    <?php if ($errorMessage !== null): ?>
        <section class="panel error">
            <strong>エラー</strong>
            <div><?= View::escape($errorMessage) ?></div>
        </section>
    <?php endif; ?>

    <?php if ($successMessage !== null): ?>
        <section class="panel notice">
            <strong>完了</strong>
            <div><?= View::escape($successMessage) ?></div>
        </section>
    <?php endif; ?>

    <section class="panel control-panel">
        <div class="section-heading">
            <h2>価格CSV取り込み</h2>
            <p>楽天証券のマーケットスピード II RSS や Excel から保存したCSVを price_history に取り込みます。</p>
        </div>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="action" value="upload_csv">
            <div class="grid cols-4 upload-grid">
                <div class="field-group">
                    <label for="base_symbol_upload">symbol</label>
                    <input id="base_symbol_upload" name="base_symbol" type="text" value="<?= View::escape($form['base_symbol']) ?>" required>
                </div>
                <div class="field-group upload-field">
                    <label for="price_csv">価格CSV</label>
                    <input id="price_csv" name="price_csv" type="file" accept=".csv,text/csv" required>
                </div>
            </div>
            <p class="caption">対応列名: 日付 / 始値 / 高値 / 安値 / 終値 / 出来高、または Date / Open / High / Low / Close / Volume。既存の symbol + 日付 は上書き更新します。</p>
            <button class="primary-button" type="submit">CSVを取り込む</button>
        </form>
    </section>

    <section class="panel control-panel">
        <form method="post">
            <input type="hidden" name="action" value="run_simulation">
            <div class="grid cols-4">
                <div class="field-group">
                    <label for="name">比較パターン名</label>
                    <input id="name" name="name" type="text" value="<?= View::escape($form['name']) ?>" required>
                </div>
                <div class="field-group">
                    <label for="start_date">開始日</label>
                    <input id="start_date" name="start_date" type="date" value="<?= View::escape($form['start_date']) ?>" required>
                </div>
                <div class="field-group">
                    <label for="end_date">終了日</label>
                    <input id="end_date" name="end_date" type="date" value="<?= View::escape($form['end_date']) ?>" required>
                </div>
                <div class="field-group">
                    <label for="currency">入力通貨</label>
                    <select id="currency" name="currency">
                        <option value="USD" <?= $form['currency'] === 'USD' ? 'selected' : '' ?>>USD</option>
                        <option value="JPY" <?= $form['currency'] === 'JPY' ? 'selected' : '' ?>>JPY</option>
                    </select>
                </div>
            </div>

            <div class="grid cols-4 symbol-grid">
                <div class="field-group">
                    <label for="base_symbol">symbol</label>
                    <input id="base_symbol" name="base_symbol" type="text" value="<?= View::escape($form['base_symbol']) ?>" required>
                </div>
            </div>

            <div class="section-heading">
                <h2>比較シナリオ</h2>
                <p>同じ初期リスク量を意識した配分を、理論値ベースで横並び比較します。</p>
            </div>
            <div class="scenario-grid">
                <?php foreach ($form['scenarios'] as $index => $scenario): ?>
                    <div class="panel scenario-card">
                        <label for="scenario-name-<?= $index ?>">シナリオ名</label>
                        <input
                            id="scenario-name-<?= $index ?>"
                            name="scenarios[<?= $index ?>][name]"
                            type="text"
                            value="<?= View::escape($scenario['name']) ?>"
                        >

                        <label class="stacked-label" for="scenario-leverage-<?= $index ?>">レバレッジ倍率</label>
                        <select id="scenario-leverage-<?= $index ?>" name="scenarios[<?= $index ?>][leverage_multiplier]">
                            <?php foreach (['1', '2', '3'] as $multiplier): ?>
                                <option value="<?= $multiplier ?>" <?= $scenario['leverage_multiplier'] === $multiplier ? 'selected' : '' ?>><?= $multiplier ?>倍</option>
                            <?php endforeach; ?>
                        </select>

                        <label class="stacked-label" for="scenario-investment-<?= $index ?>">投資額</label>
                        <input
                            id="scenario-investment-<?= $index ?>"
                            name="scenarios[<?= $index ?>][investment_amount]"
                            type="number"
                            step="0.01"
                            min="0"
                            value="<?= View::escape($scenario['investment_amount']) ?>"
                        >

                        <label class="stacked-label" for="scenario-cash-<?= $index ?>">現金保有額</label>
                        <input
                            id="scenario-cash-<?= $index ?>"
                            name="scenarios[<?= $index ?>][cash_amount]"
                            type="number"
                            step="0.01"
                            min="0"
                            value="<?= View::escape($scenario['cash_amount']) ?>"
                        >
                    </div>
                <?php endforeach; ?>
            </div>

            <p class="caption">シミュレーションは price_history の保存済みデータだけを使います。先に対象 symbol のCSVを取り込んでください。</p>
            <p class="caption">入力通貨は表示上のラベル用途です。MVPでは為替変換は行わず、金額は入力値のまま計算します。</p>
            <button class="primary-button" type="submit">シミュレーションを実行</button>
        </form>
    </section>

    <?php if ($result !== null): ?>
        <section class="panel summary-panel">
            <h2>結果概要</h2>
            <p>
                ベースデータ: <?= View::escape($result['simulation']['base_symbol']) ?> /
                実際の計算期間: <?= View::escape($result['simulation']['actual_start_date']) ?> 〜 <?= View::escape($result['simulation']['actual_end_date']) ?>
            </p>
        </section>

        <?php foreach ($result['scenarios'] as $scenario): ?>
            <?php
            $profitLossClass = (float) $scenario['metrics']['profit_loss'] >= 0 ? 'is-profit' : 'is-loss';
            $returnRateClass = (float) $scenario['metrics']['return_rate'] >= 0 ? 'is-profit' : 'is-loss';
            ?>
            <section class="panel result-panel">
                <h2><?= View::escape($scenario['name']) ?></h2>
                <p class="scenario-summary">
                    <?= View::escape((string) $scenario['leverage_multiplier']) ?>倍理論値 / 投資額 <?= View::escape($form['currency']) ?> <?= View::money((float) $scenario['investment_amount']) ?> /
                    現金 <?= View::escape($form['currency']) ?> <?= View::money((float) $scenario['cash_amount']) ?>
                </p>
                <div class="metrics">
                    <div class="metric-card metric-card-primary"><span class="metric-label">総資産</span><span class="metric-value"><?= View::escape($form['currency']) ?> <?= View::money((float) $scenario['metrics']['final_value']) ?></span></div>
                    <div class="metric-card"><span class="metric-label">損益</span><span class="metric-value <?= $profitLossClass ?>"><?= View::escape($form['currency']) ?> <?= View::money((float) $scenario['metrics']['profit_loss']) ?></span></div>
                    <div class="metric-card"><span class="metric-label">リターン率</span><span class="metric-value <?= $returnRateClass ?>"><?= View::percent((float) $scenario['metrics']['return_rate']) ?></span></div>
                    <div class="metric-card"><span class="metric-label">最大ドローダウン</span><span class="metric-value is-loss"><?= View::percent((float) $scenario['metrics']['max_drawdown']) ?></span></div>
                    <div class="metric-card"><span class="metric-label">下落期間</span><span class="metric-value"><?= View::escape((string) $scenario['metrics']['drawdown_period_days']) ?>日</span></div>
                    <div class="metric-card"><span class="metric-label">年率リターン</span><span class="metric-value <?= (float) $scenario['metrics']['annualized_return'] >= 0 ? 'is-profit' : 'is-loss' ?>"><?= View::percent((float) $scenario['metrics']['annualized_return']) ?></span></div>
                </div>
                <?php if ($scenario['metrics']['drawdown_period_start'] !== null && $scenario['metrics']['drawdown_period_end'] !== null): ?>
                    <p class="caption">
                        最長の最高値からの下落期間: <?= View::escape((string) $scenario['metrics']['drawdown_period_start']) ?> 〜 <?= View::escape((string) $scenario['metrics']['drawdown_period_end']) ?>
                    </p>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>

        <section class="panel chart-panel">
            <h2>評価額推移グラフ</h2>
            <div class="chart-wrap">
                <canvas id="comparisonChart" height="120"></canvas>
            </div>
        </section>

        <section class="panel table-panel">
            <h2>日別評価額テーブル</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>日付</th>
                        <?php foreach ($result['scenarios'] as $scenario): ?>
                            <th><?= View::escape($scenario['name']) ?></th>
                        <?php endforeach; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($tableRows as $row): ?>
                        <tr>
                            <td><?= View::escape((string) $row['result_date']) ?></td>
                            <?php foreach ($result['scenarios'] as $scenario): ?>
                                <td><?= View::escape($form['currency']) ?> <?= View::money((float) $row['scenario_' . $scenario['id']]) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <script>
            const labels = <?= View::json($chartLabels) ?>;
            const datasets = <?= View::json($chartDatasets) ?>;
            const palette = ['#22D3EE', '#3B82F6', '#10B981', '#F59E0B', '#EF4444'];

            new Chart(document.getElementById('comparisonChart'), {
                type: 'line',
                data: {
                    labels,
                    datasets: datasets.map((dataset, index) => ({
                        label: dataset.label,
                        data: dataset.data,
                        borderColor: palette[index % palette.length],
                        backgroundColor: palette[index % palette.length],
                        pointRadius: 0,
                        pointHoverRadius: 4,
                        borderWidth: 2,
                        tension: 0.15,
                        fill: false,
                    })),
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        mode: 'index',
                        intersect: false,
                    },
                    plugins: {
                        legend: {
                            labels: {
                                color: '#E5E7EB',
                                boxWidth: 12,
                                boxHeight: 12,
                                padding: 18,
                                usePointStyle: true,
                                pointStyle: 'circle',
                            }
                        },
                        tooltip: {
                            backgroundColor: 'rgba(11, 16, 32, 0.94)',
                            titleColor: '#E5E7EB',
                            bodyColor: '#CBD5E1',
                            borderColor: 'rgba(34, 211, 238, 0.22)',
                            borderWidth: 1,
                            padding: 12,
                        }
                    },
                    scales: {
                        x: {
                            ticks: {
                                color: '#94A3B8',
                                maxTicksLimit: 8,
                            },
                            grid: {
                                color: 'rgba(148, 163, 184, 0.08)',
                            }
                        },
                        y: {
                            ticks: {
                                color: '#94A3B8',
                                callback(value) {
                                    return new Intl.NumberFormat('ja-JP', {
                                        maximumFractionDigits: 0,
                                    }).format(value);
                                }
                            },
                            grid: {
                                color: 'rgba(148, 163, 184, 0.08)',
                            }
                        }
                    }
                }
            });
        </script>
    <?php endif; ?>
</div>
</body>
</html>