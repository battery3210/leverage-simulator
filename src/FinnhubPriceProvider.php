<?php

declare(strict_types=1);

namespace App;

final class FinnhubPriceProvider implements PriceProviderInterface
{
    public function __construct(private readonly string $apiKey)
    {
        if ($this->apiKey === '') {
            throw new \RuntimeException('FINNHUB_API_KEY が設定されていません。');
        }
    }

    public function getDailyPrices(string $symbol, \DateTimeImmutable $startDate, \DateTimeImmutable $endDate): array
    {
        $query = http_build_query([
            'symbol' => $symbol,
            'resolution' => 'D',
            'from' => $startDate->getTimestamp(),
            'to' => $endDate->getTimestamp(),
            'token' => $this->apiKey,
        ]);

        $url = 'https://finnhub.io/api/v1/stock/candle?' . $query;
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 20,
                'ignore_errors' => true,
                'header' => "User-Agent: leverage-simulator/1.0\r\nAccept: application/json\r\n",
            ],
        ]);

        $response = @file_get_contents($url, false, $context);
        $httpStatusLine = $http_response_header[0] ?? null;

        if ($response === false) {
            $statusSuffix = $httpStatusLine !== null ? ' (' . $httpStatusLine . ')' : '';
            throw new \RuntimeException('Finnhub API から株価データを取得できませんでした。' . $statusSuffix);
        }

        try {
            $data = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            $snippet = $this->buildResponseSnippet($response);
            $statusSuffix = $httpStatusLine !== null ? ' / ' . $httpStatusLine : '';

            throw new \RuntimeException('Finnhub API が JSON 以外の応答を返しました' . $statusSuffix . ': ' . $snippet, previous: $exception);
        }

        if (($data['s'] ?? null) !== 'ok') {
            $status = (string) ($data['s'] ?? 'unknown');
            $errorMessage = $data['error'] ?? $data['message'] ?? null;
            $responseDetail = is_string($errorMessage) && $errorMessage !== ''
                ? $errorMessage
                : $this->buildResponseSnippet($response);
            $statusSuffix = $httpStatusLine !== null ? ' / ' . $httpStatusLine : '';

            throw new \RuntimeException('Finnhub API の応答が不正です: ' . $status . $statusSuffix . ' / ' . $responseDetail);
        }

        $rows = [];

        foreach ($data['t'] as $index => $timestamp) {
            $rows[] = [
                'symbol' => $symbol,
                'price_date' => gmdate('Y-m-d', (int) $timestamp),
                'open_price' => (float) $data['o'][$index],
                'high_price' => (float) $data['h'][$index],
                'low_price' => (float) $data['l'][$index],
                'close_price' => (float) $data['c'][$index],
                'volume' => isset($data['v'][$index]) ? (int) $data['v'][$index] : null,
            ];
        }

        return $rows;
    }

    private function buildResponseSnippet(string $response): string
    {
        $normalized = trim(preg_replace('/\s+/', ' ', $response) ?? '');

        if ($normalized === '') {
            return '空のレスポンス';
        }

        return mb_substr($normalized, 0, 180);
    }
}