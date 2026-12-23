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
use EcomDev\DatabaseStreaming\BatchUpdater\LiveUpdateBatchUpdater;
use EcomDev\DatabaseStreaming\BatchUpdaterBuilder;
use EcomDev\DatabaseStreaming\Connection\MagentoConnectionPool;
use EcomDev\DatabaseStreaming\Connection\MagentoConnectionPoolBuilder;
use EcomDev\DatabaseStreaming\Exception\InvalidBatchSizeException;
use EcomDev\DatabaseStreaming\Integration\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\DatabaseStreaming\Testing\FakeBatchUpdater;
use EcomDev\DatabaseStreaming\Testing\FakeConnection;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use Magento\Framework\App\ResourceConnection;
use PDOException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class LiveUpdateBatchUpdaterTest extends TestCase
{
    private const array INITIAL_ROWS = [
        [1, 1, '10.0000', '10.0000'],
        [2, 1, '20.0000', '20.0000'],
        [3, 1, '30.0000', '30.0000'],
        [4, 1, '40.0000', '40.0000'],
    ];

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
        $this->database->populateTable(
            'ecomdev_data_streaming_price_index',
            ['entity_id', 'website_id', 'price', 'final_price'],
            self::INITIAL_ROWS
        );

        $this->pool = $this->objectManager->create(MagentoConnectionPoolBuilder::class)->build();
        $this->builder = $this->objectManager->create(BatchUpdaterBuilder::class)
            ->withTable('ecomdev_data_streaming_price_index')
            ->withColumns(['entity_id', 'website_id', 'price', 'final_price'])
            ->withBatchSize(2)
            ->withOnDuplicateUpdate(['price', 'final_price']);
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
    public function replacesExistingRowsViaLiveUpdateWithPaddedDeleteChunks(): void
    {
        $updater = $this->builder->withLiveUpdate([1, 2, 3])->build($this->pool);

        $updater->start();
        $updater->write([[1, 1, '15.0000', '14.0000']]);
        $updater->finish();

        $this->assertSame('ecomdev_data_streaming_price_index', $updater->tableName());
        $this->assertSame(1, $this->pool->idleCount());
        $this->assertEquals(
            [
                [1, 1, '15.0000', '14.0000'],
                [4, 1, '40.0000', '40.0000'],
            ],
            $this->priceIndexRows()
        );
    }

    #[Test]
    public function deletesAndCommitsEvenWhenZeroRowsAreWritten(): void
    {
        $updater = $this->builder->withLiveUpdate([1, 2])->build($this->pool);

        $updater->finish();

        $this->assertSame(1, $this->pool->idleCount());
        $this->assertEquals(
            [
                [3, 1, '30.0000', '30.0000'],
                [4, 1, '40.0000', '40.0000'],
            ],
            $this->priceIndexRows()
        );
    }

    #[Test]
    public function skipsDeletesForEmptyIdListAndDelegatesReaderAndFlush(): void
    {
        $updater = $this->builder->withLiveUpdate([])->build($this->pool);

        $updater->flush();
        $row = $updater->readerConnection()
            ->prepare('SELECT entity_id FROM ecomdev_data_streaming_price_index ORDER BY entity_id ASC')
            ->executeQuery()
            ->fetchAssoc();
        $updater->finish();

        $this->assertSame(['entity_id' => 1], $row);
        $this->assertSame(1, $this->pool->idleCount());
        $this->assertEquals(self::INITIAL_ROWS, $this->priceIndexRows());
    }

    #[Test]
    public function rollsBackDeletesAndInsertsOnAbort(): void
    {
        $updater = $this->builder->withLiveUpdate([1, 2])->build($this->pool);

        $updater->start();
        $updater->write([[1, 1, '99.0000', '99.0000']], flush: false);
        $updater->abort();

        $this->assertSame(1, $this->pool->idleCount());
        $this->assertEquals(self::INITIAL_ROWS, $this->priceIndexRows());
    }

    #[Test]
    public function makesFinishAndAbortIdempotent(): void
    {
        $updater = $this->builder->withLiveUpdate([])->build($this->pool);

        $updater->finish();
        $updater->finish();
        $updater->abort();

        $this->assertSame(1, $this->pool->idleCount());
    }

    #[Test]
    public function rejectsNonPositiveBatchSizeDirectly(): void
    {
        $this->expectExceptionObject(InvalidBatchSizeException::mustBePositive(0));

        $this->objectManager->create(
            LiveUpdateBatchUpdater::class,
            [
                'inner' => FakeBatchUpdater::new($this->objectManager),
                'connection' => FakeConnection::new($this->objectManager),
                'deleteColumn' => 'entity_id',
                'batchSize' => 0,
                'entityIds' => [1],
            ]
        );
    }

    #[Test]
    public function abortsTransactionAndReleasesConnectionWhenDeleteFails(): void
    {
        $updater = $this->builder->withLiveUpdate([1, 2], 'non_existent_column')->build($this->pool);

        $this->afterSuccess = function (): void {
            $this->assertSame(1, $this->pool->idleCount());
            $this->assertEquals(self::INITIAL_ROWS, $this->priceIndexRows());
        };
        $this->expectException(PDOException::class);

        $updater->start();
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
