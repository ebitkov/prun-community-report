<?php

namespace App\FIO;

use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Makes every FIO request identify the app, and send the FIO API key when the FIO_API_KEY env var is set.
 */
#[AsDecorator('fio.client')]
final class FioHttpClient implements HttpClientInterface
{
    use DecoratorTrait;

    public const string USER_AGENT = 'prun-community-report (+https://github.com/ebitkov/prun-community-report)';

    public function __construct(
        HttpClientInterface $client,
        #[Autowire('%env(default::FIO_API_KEY)%')]
        private readonly ?string $apiKey = null,
    ) {
        $this->client = $client;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        $headers = ['User-Agent' => self::USER_AGENT];
        if (null !== $this->apiKey && '' !== $this->apiKey) {
            $headers['Authorization'] = 'FIOAPIKey ' . $this->apiKey;
        }

        /** @var array<string|int, string|list<string>> $requestHeaders */
        $requestHeaders = $options['headers'] ?? [];
        $options['headers'] = [...$requestHeaders, ...$headers];

        return $this->client->request($method, $url, $options);
    }
}
