<?php

namespace App\Services\Dnd;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class DndApiClient
{
    protected $client;

    // Kept so getMany() can build pooled requests against the same base URL.
    protected string $baseUrl;

    /**
     * Create a new class instance.
     */
    public function __construct()
    {
        $this->baseUrl = config('services.dnd.base_url');
        $this->client = Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->timeout(30)
            ->retry(3, 500);

    }

    /**
     * A client for one ruleset: https://www.dnd5eapi.co/api/2014/... or /api/2024/...
     * The default client (above) stays on base_url, so the magic item import is unchanged.
     */
    public function forRuleset(string $ruleset): static
    {
        $client = new static;
        $client->baseUrl = rtrim(config('services.dnd.root_url'), '/').'/'.$ruleset;
        $client->client = Http::baseUrl($client->baseUrl)
            ->acceptJson()
            ->timeout(30)
            ->retry(3, 500); // the API sometimes drops a request; retry before giving up

        return $client;
    }

    public function get(string $endpoint): array
    {
        return $this->client->get($endpoint)->throw()->json();
    }

    /**
     * Fetches many endpoints, $concurrency at a time, and returns their JSON in the same
     * order. One by one, ~340 spells took minutes; in parallel batches it's a fraction of that.
     * A request that fails inside the batch is tried again on its own with get(), which has
     * the retries (a pooled request doesn't retry by itself).
     *
     * @param  list<string>  $endpoints
     * @return list<array>
     */
    public function getMany(array $endpoints, int $concurrency = 10): array
    {
        $results = [];

        foreach (array_chunk($endpoints, $concurrency) as $chunk) {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn (string $endpoint) => $pool->baseUrl($this->baseUrl)->acceptJson()->timeout(30)->get($endpoint),
                $chunk,
            ));

            foreach ($chunk as $i => $endpoint) {
                $response = $responses[$i];
                $results[] = $response instanceof Response && $response->successful()
                    ? $response->json()
                    : $this->get($endpoint);
            }
        }

        return $results;
    }

    public function getAll(string $endpoint): array
    {
        $response = $this->get($endpoint);

        return $response['results'] ?? [];
    }
}
