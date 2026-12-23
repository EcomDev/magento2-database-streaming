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

use EcomDev\DatabaseStreaming\BatchUpdater;
use EcomDev\DatabaseStreaming\BatchUpdaterBuilder;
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

#[Group('slow')]
class TransactionalBatchUpdaterTest extends TestCase
{
    private static ?DbContainer $container = null;

    private DatabaseUtility $database;

    private MagentoConnectionPool $pool;

    private BatchUpdater $updater;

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
        $objectManager = ObjectManager::new()->withConfiguration(
            DatabaseConfiguration::new(DatabaseContainerFactory::deploymentConfig(self::$container)),
            StreamingConfiguration::new()
        );
        $this->database = DatabaseUtility::create($objectManager);
        $objectManager->get(ResourceConnection::class)
            ->getConnection()
            ->truncateTable('ecomdev_data_streaming_price_index');

        $this->pool = $objectManager->create(MagentoConnectionPoolBuilder::class)->build();
        $this->updater = $objectManager->create(BatchUpdaterBuilder::class)
            ->withTable('ecomdev_data_streaming_price_index')
            ->withColumns(['entity_id', 'website_id', 'price', 'final_price'])
            ->withBatchSize(2)
            ->withOnDuplicateUpdate(['price', 'final_price'])
            ->withTransaction()
            ->build($this->pool);
    }

    #[Test]
    public function commitsWrittenRowsOnFinishAndReleasesConnectionIdempotently(): void
    {
        $this->updater->write([[1, 1, '10.0000', '9.5000']], flush: false);
        $this->updater->finish();
        $this->updater->finish();

        $this->assertSame('ecomdev_data_streaming_price_index', $this->updater->tableName());
        $this->assertSame(1, $this->pool->idleCount());
        $this->assertEquals([[1, 1, '10.0000', '9.5000']], $this->priceIndexRows());
    }

    #[Test]
    public function hidesUncommittedFlushedRowsFromOtherSessionsUntilFinish(): void
    {
        $this->updater->write([[1, 1, '10.0000', '9.5000']]);
        $visibleBeforeFinish = $this->priceIndexRows();
        $this->updater->finish();

        $this->assertSame([], $visibleBeforeFinish);
        $this->assertEquals([[1, 1, '10.0000', '9.5000']], $this->priceIndexRows());
    }

    #[Test]
    public function rollsBackFlushedAndBufferedRowsOnAbortIdempotently(): void
    {
        $this->updater->write([[1, 1, '10.0000', '9.5000']]);
        $this->updater->write([[2, 1, '20.0000', '19.5000']], flush: false);
        $this->updater->abort();
        $this->updater->abort();

        $this->assertSame(1, $this->pool->idleCount());
        $this->assertSame([], $this->priceIndexRows());
    }

    #[Test]
    public function abortBeforeStartPerformsNoDatabaseWorkAndReleasesConnection(): void
    {
        $this->updater->abort();

        $this->assertSame(1, $this->pool->idleCount());
        $this->assertSame([], $this->priceIndexRows());
    }

    #[Test]
    public function delegatesFlushAndReadsUncommittedRowsThroughReaderConnection(): void
    {
        $this->updater->write([[1, 1, '10.0000', '9.5000']], flush: false);
        $this->updater->flush();
        $uncommittedRow = $this->updater->readerConnection()
            ->prepare('SELECT entity_id, final_price FROM ecomdev_data_streaming_price_index')
            ->executeQuery()
            ->fetchAssoc();
        $this->updater->finish();

        $this->assertSame(['entity_id' => 1, 'final_price' => '9.5000'], $uncommittedRow);
        $this->assertEquals([[1, 1, '10.0000', '9.5000']], $this->priceIndexRows());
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
