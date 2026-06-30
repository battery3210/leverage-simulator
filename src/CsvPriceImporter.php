<?php

declare(strict_types=1);

namespace App;

final class CsvPriceImporter
{
    public function __construct(private readonly PriceHistoryRepository $priceHistoryRepository)
    {
    }

    /**
     * @return array{imported_count:int, symbol:string}
     */
    public function import(string $symbol, string $filePath): array
    {
        if (!is_file($filePath)) {
            throw new \RuntimeException('CSVファイルが見つかりません。');
        }

        $rows = $this->readCsvRows($filePath, $symbol);

        if ($rows === []) {
            throw new \RuntimeException('取り込み対象の価格データがありません。CSVの列名と内容を確認してください。');
        }

        $this->priceHistoryRepository->upsertPrices($rows);

        return [
            'imported_count' => count($rows),
            'symbol' => $symbol,
        ];
    }

    /**
     * @return array<int, array<string, int|float|string|null>>
     */
    private function readCsvRows(string $filePath, string $symbol): array
    {
        $content = file_get_contents($filePath);

        if ($content === false) {
            throw new \RuntimeException('CSVファイルを読み込めませんでした。');
        }

        $utf8Content = mb_convert_encoding($content, 'UTF-8', 'UTF-8, SJIS-win, CP932, EUC-JP, ISO-2022-JP');
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            throw new \RuntimeException('CSV解析用の一時領域を作成できませんでした。');
        }

        fwrite($handle, $utf8Content);
        rewind($handle);

        $headerRow = fgetcsv($handle);

        if ($headerRow === false) {
            fclose($handle);
            throw new \RuntimeException('CSVのヘッダー行を読み取れませんでした。');
        }

        $headerMap = $this->resolveHeaderMap($headerRow);

        foreach (['date', 'open', 'high', 'low', 'close'] as $requiredColumn) {
            if (!array_key_exists($requiredColumn, $headerMap)) {
                fclose($handle);
                throw new \RuntimeException('CSVに必要な列が不足しています: ' . $requiredColumn);
            }
        }

        $rows = [];

        while (($csvRow = fgetcsv($handle)) !== false) {
            if ($this->isEmptyRow($csvRow)) {
                continue;
            }

            $priceDate = $this->normalizeDate((string) ($csvRow[$headerMap['date']] ?? ''));

            if ($priceDate === null) {
                continue;
            }

            $openPrice = $this->normalizeNumber((string) ($csvRow[$headerMap['open']] ?? ''));
            $highPrice = $this->normalizeNumber((string) ($csvRow[$headerMap['high']] ?? ''));
            $lowPrice = $this->normalizeNumber((string) ($csvRow[$headerMap['low']] ?? ''));
            $closePrice = $this->normalizeNumber((string) ($csvRow[$headerMap['close']] ?? ''));

            if ($openPrice === null || $highPrice === null || $lowPrice === null || $closePrice === null) {
                continue;
            }

            $volume = null;

            if (array_key_exists('volume', $headerMap)) {
                $volumeValue = $this->normalizeNumber((string) ($csvRow[$headerMap['volume']] ?? ''));
                $volume = $volumeValue !== null ? (int) round($volumeValue) : null;
            }

            $rows[] = [
                'symbol' => $symbol,
                'price_date' => $priceDate,
                'open_price' => $openPrice,
                'high_price' => $highPrice,
                'low_price' => $lowPrice,
                'close_price' => $closePrice,
                'volume' => $volume,
            ];
        }

        fclose($handle);

        usort(
            $rows,
            static fn (array $left, array $right): int => strcmp((string) $left['price_date'], (string) $right['price_date'])
        );

        return $rows;
    }

    /**
     * @param array<int, string|null> $headerRow
     * @return array<string, int>
     */
    private function resolveHeaderMap(array $headerRow): array
    {
        $map = [];

        foreach ($headerRow as $index => $columnName) {
            $canonical = $this->matchCanonicalHeader($this->normalizeHeader((string) $columnName));

            if ($canonical !== null && !array_key_exists($canonical, $map)) {
                $map[$canonical] = $index;
            }
        }

        return $map;
    }

    private function normalizeHeader(string $header): string
    {
        $trimmed = preg_replace('/^\xEF\xBB\xBF/u', '', trim($header)) ?? trim($header);
        $lower = mb_strtolower($trimmed);

        return preg_replace('/[^a-z0-9\p{Han}\p{Hiragana}\p{Katakana}]+/u', '', $lower) ?? $lower;
    }

    private function matchCanonicalHeader(string $header): ?string
    {
        $aliases = [
            'date' => ['date', 'pricedate', 'tradedate', '日付', '年月日', '日'],
            'open' => ['open', 'openprice', 'openingprice', '始値', '始'],
            'high' => ['high', 'highprice', '高値', '高'],
            'low' => ['low', 'lowprice', '安値', '安'],
            'close' => ['close', 'closeprice', 'closingprice', '終値', '終', '現在値'],
            'volume' => ['volume', 'vol', 'tradingvolume', '出来高'],
        ];

        foreach ($aliases as $canonical => $candidates) {
            if (in_array($header, $candidates, true)) {
                return $canonical;
            }
        }

        return null;
    }

    private function normalizeDate(string $value): ?string
    {
        $normalized = trim($value);

        if ($normalized === '') {
            return null;
        }

        $normalized = str_replace(['年', '月'], ['-', '-'], $normalized);
        $normalized = str_replace(['日', '.', '/'], ['', '-', '-'], $normalized);

        try {
            return (new \DateTimeImmutable($normalized))->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalizeNumber(string $value): ?float
    {
        $normalized = trim(str_replace([',', ' '], '', $value));

        if ($normalized === '' || !is_numeric($normalized)) {
            return null;
        }

        return (float) $normalized;
    }

    /**
     * @param array<int, string|null> $row
     */
    private function isEmptyRow(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }
}