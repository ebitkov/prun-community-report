<?php

namespace App\Tests\FIO;

use App\FIO\Client;
use App\Tests\DatabaseTestCase;
use App\Tests\Fake\FakeFio;

final class ClientTest extends DatabaseTestCase
{
    public function testTheFioClientTalksToTheFakeFioAndIdentifiesTheApp(): void
    {
        $fakeFio = self::service(FakeFio::class);
        $fakeFio->respond('https://rest.fnar.net/material/allmaterials', '[]');

        $materials = self::service(Client::class)->getMaterials();

        self::assertCount(0, $materials);
        $requests = $fakeFio->requests();
        self::assertCount(1, $requests);
        self::assertContains(
            'User-Agent: prun-community-report (+https://github.com/ebitkov/prun-community-report)',
            $requests[0]['options']['headers'],
        );
    }
}
