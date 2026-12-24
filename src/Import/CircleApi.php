<?php

namespace Forumwright\Import;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Circle's Admin API v2 (https://app.circle.so/api/admin/v2), read only. Every list is paged the same way:
 * {page, per_page, has_next_page, count, records}. Circle counts requests against a monthly allowance (5,000 on
 * Business), so the importer asks for 100 records a page and never re-reads what it already has.
 */
final class CircleApi
{
    public const BASE = 'https://app.circle.so/api/admin/v2/';

    private ?string $scheme = null;

    public function __construct(private readonly string $token) {}

    /**
     * One page of a list.
     *
     * @param  array<string, mixed>  $query
     * @return array{records: list<array<string, mixed>>, more: bool, count: int}
     */
    public function page(string $path, int $page, array $query = [], int $perPage = 100): array
    {
        $body = $this->get($path, $query + ['page' => $page, 'per_page' => $perPage]);

        return ['records' => array_values(array_filter((array) ($body['records'] ?? []), 'is_array')), 'more' => (bool) ($body['has_next_page'] ?? false), 'count' => (int) ($body['count'] ?? 0)];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        if (trim($this->token) === '') {
            throw new RuntimeException('Add your Circle API token first (Circle → Settings → Developers → API tokens).');
        }
        // Circle's guide says "Bearer"; its API reference says "Token". Try the first, keep whichever works.
        foreach ($this->scheme ? [$this->scheme] : ['Bearer', 'Token'] as $scheme) {
            $res = Http::timeout(30)->connectTimeout(8)->acceptJson()->withHeaders(['Authorization' => $scheme.' '.$this->token])->get(self::BASE.ltrim($path, '/'), $query);
            if ($res->status() === 401 && $this->scheme === null && $scheme === 'Bearer') {
                continue;
            }
            $this->scheme = $scheme;
            if ($res->status() === 403) {
                throw new RuntimeException('Circle refused: this community isn’t on a plan with Admin API access, or the token can’t read it.', 403);
            }
            if ($res->status() === 429) {
                throw new RuntimeException('Circle says to slow down (too many requests, or this month’s API allowance is used up). The import carries on where it stopped when you run it again.');
            }
            if ($res->status() === 401) {
                throw new RuntimeException('Circle didn’t accept that API token.');
            }
            $res->throw();

            return (array) $res->json();
        }

        throw new RuntimeException('Circle didn’t accept that API token.');
    }
}
