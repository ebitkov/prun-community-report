<?php

namespace App\Tests\Fake;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Stands in for FIO (and every other HTTP source) in the test environment.
 *
 * It is the MockHttpClient response factory: it answers each request from the routes a test gave it, answers 404
 * otherwise, and keeps every request so tests can check what was sent.
 */
final class FakeFio
{
    /** @var array<string, array{body: string, status: int}> */
    private array $routes = [];

    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private array $requests = [];

    public function respond(string $url, string $body, int $status = 200): void
    {
        $this->routes[$url] = ['body' => $body, 'status' => $status];
    }

    /**
     * @return list<array{method: string, url: string, options: array<string, mixed>}>
     */
    public function requests(): array
    {
        return $this->requests;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function __invoke(string $method, string $url, array $options = []): ResponseInterface
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

        if (isset($this->routes[$url])) {
            return new MockResponse($this->routes[$url]['body'], ['http_code' => $this->routes[$url]['status']]);
        }

        return new MockResponse('', ['http_code' => 404]);
    }
}
