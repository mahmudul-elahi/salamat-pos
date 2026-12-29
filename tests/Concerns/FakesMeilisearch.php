<?php

declare(strict_types=1);

namespace Tests\Concerns;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Laravel\Scout\EngineManager;
use Meilisearch\Client as Meilisearch;
use Psr\Http\Message\RequestInterface;

trait FakesMeilisearch
{
    /** @var list<array{method: string, path: string, data: array<mixed>}> */
    private array $meilisearchRequests = [];

    /**
     * Answer every request with this body, or with what the callback returns for the request data.
     *
     * @param  array<string, mixed>|callable(array<mixed>): array<string, mixed>  $body
     */
    private function fakeMeilisearch(array|callable $body = ['taskUid' => 1], int $status = 200): void
    {
        config(['scout.driver' => 'meilisearch']);
        $this->meilisearchRequests = [];

        $handler = function (RequestInterface $request) use ($body, $status) {
            $data = json_decode((string) $request->getBody(), true) ?? [];
            $this->meilisearchRequests[] = ['method' => $request->getMethod(), 'path' => $request->getUri()->getPath(), 'data' => $data];

            return Create::promiseFor(new Response($status, ['Content-Type' => 'application/json'], json_encode(is_callable($body) ? $body($data) : $body)));
        };

        $this->app->instance(Meilisearch::class, new Meilisearch('http://meili.test', 'secret', new HttpClient(['handler' => $handler])));
        $this->app->forgetInstance(EngineManager::class);
    }

    /**
     * @return list<array<mixed>>
     */
    private function meilisearchData(string $path): array
    {
        return array_column(array_filter($this->meilisearchRequests, fn (array $request): bool => $request['path'] === $path), 'data');
    }
}
