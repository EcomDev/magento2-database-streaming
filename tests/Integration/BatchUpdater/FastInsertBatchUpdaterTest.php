<?php

/**
 * Copyright (c) 2026 EcomDev B.V.
 *
 * This file is dual-licensed under:
 * 1. GNU General Public License v3.0 (GPL-3.0-or-later) - see LICENSE
 * 2. Commercial License - see COMMERCIAL-LICENSE.md
 *
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Commercial
 */

declare(strict_types=1);

namespace EcomDev\DatabaseStreaming\Integration\BatchUpdater;

use Closure;
use EcomDev\DatabaseStreaming\BatchUpdater;
use EcomDev\DatabaseStreaming\BatchUpdater\DefaultBatchUpdater;
use EcomDev\DatabaseStreaming\BatchUpdater\FastInsertBatchUpdater;
use EcomDev\DatabaseStreaming\BatchUpdaterBuilder;
use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\Connection\MagentoConnectionPool;
use EcomDev\DatabaseStreaming\Connection\MagentoConnectionPoolBuilder;
use EcomDev\DatabaseStreaming\Integration\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[Group('slow')]
class FastInsertBatchUpdaterTest extends TestCase
{
    private static ?DbContainer $container = null;

    private ObjectManager $objectManager;

    private DatabaseUtility $database;

    private MagentoConnectionPool $pool;

    private BatchUpdaterBuilder $builder;

    private ?Closure $afterSuccess = null;

    public static function setUpBeforeClass(): void
    {
        self::$container = DatabaseContainerFactory::createWithSchema();
    }

    public static function tearDownAfterClass(): void
    {
        self::$container = null;
    }

    protected function setUp(): void
    {
        $this->objectManager = ObjectManager::new()->withConfiguration(
            DatabaseConfiguration::new(DatabaseContainerFactory::deploymentConfig(self::$container)),
            StreamingConfiguration::new()
        );
        $this->database = DatabaseUtility::create($this->objectManager);
        $this->objectManager->get(ResourceConnection::class)
            ->getConnection()
            ->truncateTable('ecomdev_data_streaming_price_index');

        $this->pool = $this->objectManager->create(MagentoConnectionPoolBuilder::class)->build();
        $this->builder = $this->objectManager->create(BatchUpdaterBuilder::class)
            ->withTable('ecomdev_data_streaming_price_index')
            ->withColumns(['entity_id', 'website_id', 'price', 'final_price'])
            ->withBatchSize(2)
            ->withFastInsert();
    }

    protected function tearDown(): void
    {
        $callback = $this->afterSuccess;
        $this->afterSuccess = null;
        if ($callback !== null && $this->status()->isSuccess()) {
            $callback();
        }
    }

    #[Test]
    public function disablesUniqueChecksDuringWriteAndRestoresOnFinish(): void
    {
        $updater = $this->builder->build($this->pool);

        $updater->write([[1, 1, '10.0000', '9.5000']], flush: false);
        $uniqueChecksDuringWrite = $this->readUniqueChecks($updater->readerConnection());
        $updater->finish();
        $uniqueChecksAfterFinish = $this->readUniqueChecksFromPool();

        $this->assertSame('ecomdev_data_streaming_price_index', $updater->tableName());
        $this->assertSame(0, $uniqueChecksDuringWrite);
        $this->assertSame(1, $uniqueChecksAfterFinish);
        $this->assertSame(1, $this->pool->idleCount());
        $this->assertEquals([[1, 1, '10.0000', '9.5000']], $this->priceIndexRows());
    }

    #[Test]
    public function rollsBackWritesAndRestoresUniqueChecksOnAbort(): void
    {
        $updater = $this->builder->build($this->pool);

        $updater->write([[1, 1, '10.0000', '9.5000']]);
        $updater->write([[2, 1, '20.0000', '19.5000']], flush: false);
        $updater->abort();
        $uniqueChecksAfterAbort = $this->readUniqueChecksFromPool();

        $this->assertSame(1, $uniqueChecksAfterAbort);
        $this->assertSame(1, $this->pool->idleCount());
        $this->assertSame([], $this->priceIndexRows());
    }

    #[Test]
    public function abortBeforeStartPerformsNoDatabaseWorkAndReleasesConnection(): void
    {
        $updater = $this->builder->build($this->pool);

        $updater->abort();
        $uniqueChecksAfterAbort = $this->readUniqueChecksFromPool();

        $this->assertSame(1, $uniqueChecksAfterAbort);
        $this->assertSame(1, $this->pool->idleCount());
        $this->assertSame([], $this->priceIndexRows());
    }

    #[Test]
    public function delegatesFlushAndMakesFinishAndAbortIdempotent(): void
    {
        $updater = $this->builder->build($this->pool);

        $updater->flush();
        $updater->finish();
        $updater->finish();
        $updater->abort();
        $uniqueChecksAfterFinish = $this->readUniqueChecksFromPool();

        $this->assertSame(1, $uniqueChecksAfterFinish);
        $this->assertSame(1, $this->pool->idleCount());
    }

    #[Test]
    public function restoresUniqueChecksAndRollsBackWhenInnerStartThrows(): void
    {
        $connection = $this->pool->acquire();
        $updater = $this->objectManager->create(
            FastInsertBatchUpdater::class,
            [
                'inner' => $this->createFailingInnerUpdater($connection),
                'connection' => $connection,
            ]
        );

        $this->afterSuccess = function () use ($connection): void {
            $this->assertFalse($connection->isInTransaction());
            $this->assertSame(1, $this->pool->idleCount());
            $this->assertSame(1, $this->readUniqueChecksFromPool());
        };
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('start failed');

        $updater->start();
    }

    private function createFailingInnerUpdater(Connection $connection): BatchUpdater
    {
        $inner = $this->objectManager->create(
            DefaultBatchUpdater::class,
            [
                'tableName' => 'ecomdev_data_streaming_price_index',
                'columns' => ['entity_id', 'website_id', 'price', 'final_price'],
                'updateColumns' => [],
                'batchSize' => 2,
                'connection' => $connection,
                'connectionPool' => $this->pool,
            ]
        );

        return new class ($inner) implements BatchUpdater {
            public function __construct(
                private readonly BatchUpdater $inner
            ) {
            }

            public function tableName(): string
            {
                return $this->inner->tableName();
            }

            public function start(): void
            {
                throw new RuntimeException('start failed');
            }

            /**
             * Delegates streaming writes to wrapped batch updater
             *
             * @param iterable<list<scalar|null>> $rows
             */
            public function write(iterable $rows, bool $flush = true): void
            {
                $this->inner->write($rows, $flush);
            }

            public function flush(): void
            {
                $this->inner->flush();
            }

            public function readerConnection(): Connection
            {
                return $this->inner->readerConnection();
            }

            public function finish(): void
            {
                $this->inner->finish();
            }

            public function abort(): void
            {
                $this->inner->abort();
            }
        };
    }

    private function readUniqueChecksFromPool(): int
    {
        $connection = $this->pool->acquire();
        $value = $this->readUniqueChecks($connection);
        $this->pool->release($connection);

        return $value;
    }

    private function readUniqueChecks(Connection $connection): int
    {
        $result = $connection->prepare('SELECT @@unique_checks')->executeQuery();
        return $result->fetch();
    }

    /**
     * Fetches ordered rows from ecomdev_data_streaming_price_index
     *
     * @return list<list<mixed>>
     */
    private function priceIndexRows(): array
    {
        return $this->database->tableData(
            'ecomdev_data_streaming_price_index',
            ['entity_id', 'website_id', 'price', 'final_price'],
            order: ['entity_id ASC', 'website_id ASC']
        );
    }
}
