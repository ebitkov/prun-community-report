<?php

namespace App\Tests\Doctrine;

use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\SQLitePlatform;

final class SqliteTest extends DatabaseTestCase
{
    public function testTheDatabaseIsSqliteInWalMode(): void
    {
        $connection = self::service(Connection::class);

        self::assertInstanceOf(SQLitePlatform::class, $connection->getDatabasePlatform());
        self::assertSame('wal', $connection->fetchOne('PRAGMA journal_mode'));
    }

}
