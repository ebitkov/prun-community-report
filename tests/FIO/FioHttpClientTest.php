<?php

namespace App\Tests\FIO;

use App\FIO\FioHttpClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class FioHttpClientTest extends TestCase
{
    public function testEveryRequestIdentifiesTheApp(): void
    {
        $response = $this->request(apiKey: null);

        self::assertContains(
            'User-Agent: prun-community-report (+https://github.com/ebitkov/prun-community-report)',
            $response->getRequestOptions()['headers'],
        );
    }

    public function testWithoutAnApiKeyRequestsAreAnonymous(): void
    {
        foreach ([null, ''] as $apiKey) {
            $headers = $this->request($apiKey)->getRequestOptions()['headers'];

            self::assertSame([], preg_grep('/^Authorization:/i', $headers));
        }
    }

    public function testWithAnApiKeyRequestsSendIt(): void
    {
        $headers = $this->request('secret-key')->getRequestOptions()['headers'];

        self::assertContains('Authorization: FIOAPIKey secret-key', $headers);
    }

    public function testARequestKeepsItsOwnHeaders(): void
    {
        $headers = $this->request(null, ['headers' => ['accept' => 'application/json']])->getRequestOptions()['headers'];

        self::assertContains('accept: application/json', $headers);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function request(?string $apiKey, array $options = []): MockResponse
    {
        $response = new MockResponse('[]');
        $client = new FioHttpClient(new MockHttpClient($response, 'https://rest.fnar.net/'), $apiKey);

        $client->request('GET', '/material/allmaterials', $options)->getContent();

        return $response;
    }
}
