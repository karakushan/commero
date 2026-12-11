<?php

namespace Commero\Services;

use Commero\Exceptions\NovaPoshtaException;
use Commero\Models\SiteSetting;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Nova Post international API (api.novapost.com): branches and parcel lockers
 * outside Ukraine (Poland, Spain, ...). Returns the same {ref, name} shape as
 * NovaPoshtaService so the checkout UI can use either one.
 */
class NovaPostService
{
    private const API_URL = 'https://api.novapost.com/v.1.0/';

    private const TOKEN_TTL_MINUTES = 55;

    public function hasApiKey(): bool
    {
        return filled($this->getApiKey());
    }

    /**
     * Nova Post has no settlement search endpoint, so cities are collected
     * from the divisions that match the query.
     *
     * @return list<array{ref: string, name: string}>
     */
    public function searchSettlements(string $countryCode, string $query, int $limit = 20): array
    {
        $countryCode = $this->normalizeCountry($countryCode);
        $normalizedQuery = trim($query);

        if ($countryCode === '' || mb_strlen($normalizedQuery) < 2) {
            return [];
        }

        return Cache::remember(
            'nova_post:settlements:v1:'.md5($countryCode.'|'.mb_strtolower($normalizedQuery).'|'.$limit),
            now()->addMinutes(30),
            function () use ($countryCode, $normalizedQuery, $limit): array {
                $items = $this->request('divisions', [
                    'countryCodes' => [$countryCode],
                    'textSearch' => $normalizedQuery,
                    'limit' => 100,
                    'page' => 1,
                ]);

                $needle = mb_strtolower($normalizedQuery);

                return collect($items)
                    ->map(function (array $item): ?array {
                        $settlement = $item['settlement'] ?? null;
                        $ref = trim((string) ($settlement['id'] ?? ''));
                        $name = trim((string) ($settlement['name'] ?? ''));

                        if ($ref === '' || $name === '') {
                            return null;
                        }

                        $region = $settlement['region'] ?? '';
                        $region = trim((string) (is_array($region) ? ($region['name'] ?? '') : $region));

                        return [
                            'ref' => $ref,
                            'name' => $region !== '' ? "{$name} ({$region})" : $name,
                            'plain' => $name,
                        ];
                    })
                    ->filter()
                    ->unique('ref')
                    ->sortBy(fn (array $s): string => (str_starts_with(mb_strtolower($s['plain']), $needle) ? '0' : '1').mb_strtolower($s['plain']))
                    ->take($limit)
                    ->map(fn (array $s): array => ['ref' => $s['ref'], 'name' => $s['name']])
                    ->values()
                    ->all();
            }
        );
    }

    /**
     * @return list<array{ref: string, name: string}>
     */
    public function getWarehouses(string $countryCode, string $settlementId): array
    {
        $countryCode = $this->normalizeCountry($countryCode);
        $settlementId = trim($settlementId);

        if ($countryCode === '' || $settlementId === '') {
            return [];
        }

        return Cache::remember(
            'nova_post:divisions:v1:'.$countryCode.':'.$settlementId,
            now()->addHours(6),
            function () use ($countryCode, $settlementId): array {
                $items = $this->request('divisions', [
                    'countryCodes' => [$countryCode],
                    'settlementIds' => [$settlementId],
                    'limit' => 500,
                    'page' => 1,
                ]);

                return collect($items)
                    ->reject(fn (array $item): bool => (bool) ($item['prohibitedIssuance'] ?? false))
                    ->map(function (array $item): ?array {
                        $ref = trim((string) ($item['id'] ?? ''));
                        $title = trim((string) ($item['name'] ?? $item['shortName'] ?? ''));
                        $address = trim((string) ($item['displayAddress'] ?? $item['address'] ?? ''));

                        if ($ref === '' || ($title === '' && $address === '')) {
                            return null;
                        }

                        return [
                            'ref' => $ref,
                            'name' => $address !== '' && ! str_contains($title, $address)
                                ? trim($title.', '.$address, ', ')
                                : $title,
                        ];
                    })
                    ->filter()
                    ->sortBy(fn (array $division): string => mb_strtolower($division['name']))
                    ->values()
                    ->all();
            }
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function request(string $path, array $query, bool $retried = false): array
    {
        $response = Http::acceptJson()
            ->timeout(10)
            ->withHeaders(['Authorization' => $this->token()])
            ->get(self::API_URL.$path.'?'.$this->buildQuery($query));

        if ($response->status() === 401 && ! $retried) {
            Cache::forget($this->tokenCacheKey());

            return $this->request($path, $query, true);
        }

        if ($response->failed()) {
            throw new NovaPoshtaException($this->errorMessage($response) ?? __('Nova Post service is temporarily unavailable.'));
        }

        $payload = $response->json();

        return $payload['items'] ?? $payload['data'] ?? [];
    }

    /**
     * The API expects repeated `key[]=value` pairs, not indexed `key[0]=value`.
     */
    private function buildQuery(array $query): string
    {
        $parts = [];

        foreach ($query as $key => $value) {
            foreach ((array) $value as $item) {
                $parts[] = rawurlencode(is_array($value) ? $key.'[]' : $key).'='.rawurlencode((string) $item);
            }
        }

        return implode('&', $parts);
    }

    private function token(): string
    {
        $apiKey = $this->getApiKey();

        if (blank($apiKey)) {
            throw new NovaPoshtaException(__('Nova Post API key is not configured.'));
        }

        return Cache::remember($this->tokenCacheKey(), now()->addMinutes(self::TOKEN_TTL_MINUTES), function () use ($apiKey): string {
            $response = Http::acceptJson()
                ->timeout(10)
                ->get(self::API_URL.'clients/authorization', ['apiKey' => $apiKey]);

            $jwt = $response->successful() ? (string) $response->json('jwt', '') : '';

            if ($jwt === '') {
                throw new NovaPoshtaException($this->errorMessage($response) ?? __('Unable to authorize in Nova Post.'));
            }

            return $jwt;
        });
    }

    private function errorMessage(Response $response): ?string
    {
        $message = $response->json('message') ?? $response->json('errors.0.message') ?? null;

        return is_string($message) && $message !== '' ? $message : null;
    }

    private function tokenCacheKey(): string
    {
        return 'nova_post:jwt:'.md5((string) $this->getApiKey());
    }

    private function normalizeCountry(string $countryCode): string
    {
        $countryCode = strtoupper(trim($countryCode));

        return preg_match('/^[A-Z]{2}$/', $countryCode) ? $countryCode : '';
    }

    private function getApiKey(): ?string
    {
        return SiteSetting::query()->first()?->nova_post_api_key;
    }
}
