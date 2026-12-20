<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

/**
 * Готовит тестовую БД: один раз создаёт схему, затем очищает таблицы перед каждым тестом.
 */
trait DatabaseTestTrait
{
    private static bool $schemaReady = false;

    /** @var list<string> */
    private static array $tables = ['order_book', '`order`', 'book', 'customer'];

    protected function resetDatabase(EntityManagerInterface $em): void
    {
        $connection = $em->getConnection();

        if (!self::$schemaReady) {
            $connection->executeStatement('SET FOREIGN_KEY_CHECKS=0');
            foreach (self::$tables as $table) {
                $connection->executeStatement('DROP TABLE IF EXISTS ' . $table);
            }
            $connection->executeStatement('SET FOREIGN_KEY_CHECKS=1');

            $schemaTool = new SchemaTool($em);
            $schemaTool->createSchema($em->getMetadataFactory()->getAllMetadata());
            self::$schemaReady = true;

            return;
        }

        $connection->executeStatement('SET FOREIGN_KEY_CHECKS=0');
        foreach (self::$tables as $table) {
            $connection->executeStatement('TRUNCATE TABLE ' . $table);
        }
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS=1');
    }
}
