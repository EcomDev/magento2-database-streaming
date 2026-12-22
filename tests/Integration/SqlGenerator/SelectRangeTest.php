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

namespace EcomDev\DatabaseStreaming\Integration\SqlGenerator;

use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\ConnectionPool;
use EcomDev\DatabaseStreaming\ConnectionPoolBuilder;
use EcomDev\DatabaseStreaming\Exception\EmptyIdentifierException;
use EcomDev\DatabaseStreaming\Exception\InvalidBatchSizeException;
use EcomDev\DatabaseStreaming\Integration\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\DatabaseStreaming\SqlGenerator\IdentifierQuoter;
use EcomDev\DatabaseStreaming\SqlGenerator\SelectRange;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class SelectRangeTest extends TestCase
{
    private static ?DbContainer $container = null;

    private SelectRange $selectRange;

    private ConnectionPool $connectionPool;

    private Connection $connection;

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
        $database = DatabaseUtility::create($objectManager);
        $resource = $objectManager->get(ResourceConnection::class)->getConnection();
        $resource->truncateTable('ecomdev_data_streaming_entity');
        $resource->truncateTable('ecomdev_data_streaming_attribute');
        $resource->truncateTable('ecomdev_data_streaming_price_index');
        $database->populateTable(
            'ecomdev_data_streaming_entity',
            ['entity_id', 'sku', 'type_id'],
            [
                [5000, 'sku-5000', 'simple'],
                [5, 'sku-5', 'bundle'],
                [9999, 'sku-9999', 'bundle'],
                [1, 'sku-1', 'bundle'],
                [250, 'sku-250', 'simple'],
                [4999, 'sku-4999', 'simple'],
            ]
        );
        $database->populateTable(
            'ecomdev_data_streaming_attribute',
            ['value_id', 'entity_id', 'store_id', 'value'],
            [
                [1, 1, 0, 'a'],
                [2, 1, 1, 'b'],
                [3, 5, 0, 'c'],
                [4, 250, 0, 'd'],
                [5, 250, 1, 'e'],
            ]
        );
        $database->populateTable(
            'ecomdev_data_streaming_price_index',
            ['entity_id', 'website_id', 'price', 'final_price'],
            [
                [0, 1, '10.0000', '10.0000'],
                [15, 1, '20.0000', '20.0000'],
            ]
        );

        $this->selectRange = new SelectRange(new IdentifierQuoter());
        $this->connectionPool = $objectManager->create(ConnectionPoolBuilder::class)->build();
        $this->connection = $this->connectionPool->acquire();
    }

    protected function tearDown(): void
    {
        $this->connectionPool->release($this->connection);
    }

    #[Test]
    public function usesDefaultBatchSize(): void
    {
        $select = $this->connection->select()->from('ecomdev_data_streaming_entity');

        $rangeSelect = $this->selectRange->build($select, 'entity_id');

        $this->assertSame(
            [
                ['min_id' => 1, 'max_id' => 4999],
                ['min_id' => 5000, 'max_id' => 9999],
            ],
            $this->fetchAllAssoc($rangeSelect)
        );
    }

    #[Test]
    public function groupsSparseIdsIntoOrderedRangesSkippingGaps(): void
    {
        $select = $this->connection->select()->from('ecomdev_data_streaming_entity');

        $rangeSelect = $this->selectRange->withBatchSize(100)->build($select, 'entity_id');

        $this->assertSame(
            [
                ['min_id' => 1, 'max_id' => 5],
                ['min_id' => 250, 'max_id' => 250],
                ['min_id' => 4999, 'max_id' => 4999],
                ['min_id' => 5000, 'max_id' => 5000],
                ['min_id' => 9999, 'max_id' => 9999],
            ],
            $this->fetchAllAssoc($rangeSelect)
        );
    }

    #[Test]
    public function withBatchSizeReturnsImmutableInstanceWithoutMutatingOriginal(): void
    {
        $select = $this->connection->select()->from('ecomdev_data_streaming_entity');

        $smallBatch = $this->selectRange->withBatchSize(500);

        $this->assertSame(
            [
                ['min_id' => 1, 'max_id' => 250],
                ['min_id' => 4999, 'max_id' => 4999],
                ['min_id' => 5000, 'max_id' => 5000],
                ['min_id' => 9999, 'max_id' => 9999],
            ],
            $this->fetchAllAssoc($smallBatch->build($select, 'entity_id'))
        );
        $this->assertSame(
            [
                ['min_id' => 1, 'max_id' => 4999],
                ['min_id' => 5000, 'max_id' => 9999],
            ],
            $this->fetchAllAssoc($this->selectRange->build($select, 'entity_id'))
        );
    }

    #[Test]
    public function handlesZeroPrimaryKeyOnUnsignedColumn(): void
    {
        $select = $this->connection->select()->from('ecomdev_data_streaming_price_index');

        $rangeSelect = $this->selectRange->withBatchSize(10)->build($select, 'entity_id');

        $this->assertSame(
            [
                ['min_id' => 0, 'max_id' => 0],
                ['min_id' => 15, 'max_id' => 15],
            ],
            $this->fetchAllAssoc($rangeSelect)
        );
    }

    #[Test]
    public function preservesWhereFilterAndSkipsEmptyBuckets(): void
    {
        $select = $this->connection->select()
            ->from(['e' => 'ecomdev_data_streaming_entity'])
            ->where('e.type_id = ?', 'bundle');

        $rangeSelect = $this->selectRange->withBatchSize(100)->build($select, 'e.entity_id');

        $this->assertSame(
            [
                ['min_id' => 1, 'max_id' => 5],
                ['min_id' => 9999, 'max_id' => 9999],
            ],
            $this->fetchAllAssoc($rangeSelect)
        );
    }

    #[Test]
    public function doesNotDuplicateRangesOnOneToManyJoin(): void
    {
        $select = $this->connection->select()
            ->from(['e' => 'ecomdev_data_streaming_entity'], ['e.entity_id'])
            ->join(['a' => 'ecomdev_data_streaming_attribute'], 'a.entity_id = e.entity_id', []);

        $rangeSelect = $this->selectRange->withBatchSize(100)->build($select, 'e.entity_id');

        $this->assertSame(
            [
                ['min_id' => 1, 'max_id' => 5],
                ['min_id' => 250, 'max_id' => 250],
            ],
            $this->fetchAllAssoc($rangeSelect)
        );
    }

    #[Test]
    public function resetsColumnsGroupOrderAndLimitWithoutMutatingOriginalSelect(): void
    {
        $select = $this->connection->select()
            ->from(['e' => 'ecomdev_data_streaming_entity'], ['entity_type' => 'e.type_id'])
            ->group('entity_type')
            ->order('entity_type DESC')
            ->limit(1, 1);
        $originalSql = (string)$select->assemble();

        $rangeSelect = $this->selectRange->build($select, 'e.entity_id');

        $this->assertSame($originalSql, (string)$select->assemble());
        $this->assertSame(
            [
                ['min_id' => 1, 'max_id' => 4999],
                ['min_id' => 5000, 'max_id' => 9999],
            ],
            $this->fetchAllAssoc($rangeSelect)
        );
    }

    #[Test]
    public function includesDistinctCountPerRangeWhenWithRangeCountEnabled(): void
    {
        $select = $this->connection->select()
            ->from(['e' => 'ecomdev_data_streaming_entity'], ['e.entity_id'])
            ->join(['a' => 'ecomdev_data_streaming_attribute'], 'a.entity_id = e.entity_id', []);

        $rangeSelect = $this->selectRange->withBatchSize(100)->withRangeCount()->build($select, 'e.entity_id');

        $this->assertSame(
            [
                ['min_id' => 1, 'max_id' => 5, 'total' => 2],
                ['min_id' => 250, 'max_id' => 250, 'total' => 1],
            ],
            $this->fetchAllAssoc($rangeSelect)
        );
    }

    #[Test]
    public function withRangeCountReturnsImmutableInstanceWithoutMutatingOriginal(): void
    {
        $select = $this->connection->select()->from('ecomdev_data_streaming_entity');

        $withCount = $this->selectRange->withRangeCount();

        $this->assertSame(
            [
                ['min_id' => 1, 'max_id' => 4999, 'total' => 4],
                ['min_id' => 5000, 'max_id' => 9999, 'total' => 2],
            ],
            $this->fetchAllAssoc($withCount->build($select, 'entity_id'))
        );
        $this->assertSame(
            [
                ['min_id' => 1, 'max_id' => 4999],
                ['min_id' => 5000, 'max_id' => 9999],
            ],
            $this->fetchAllAssoc($this->selectRange->build($select, 'entity_id'))
        );
    }

    #[Test]
    public function returnsEmptyResultWhenNoRowsMatch(): void
    {
        $select = $this->connection->select()
            ->from('ecomdev_data_streaming_entity')
            ->where('type_id = ?', 'virtual');

        $rangeSelect = $this->selectRange->build($select, 'entity_id');

        $this->assertSame([], $this->fetchAllAssoc($rangeSelect));
    }

    #[Test]
    #[DataProvider('nonPositiveBatchSizes')]
    public function rejectsNonPositiveBatchSize(int $batchSize): void
    {
        $select = $this->connection->select()->from('ecomdev_data_streaming_entity');

        $this->expectExceptionObject(InvalidBatchSizeException::mustBePositive($batchSize));

        $this->selectRange->withBatchSize($batchSize)->build($select, 'entity_id');
    }

    /**
     * Provides invalid non-positive batch sizes
     *
     * @return iterable<string, array{int}>
     */
    public static function nonPositiveBatchSizes(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-5];
    }

    #[Test]
    public function rejectsEmptyPrimaryKey(): void
    {
        $select = $this->connection->select()->from('ecomdev_data_streaming_entity');

        $this->expectExceptionObject(EmptyIdentifierException::emptyIdentifier());

        $this->selectRange->build($select, '');
    }

    /**
     * Executes a Select and collects all associative rows
     *
     * @return list<array<string, scalar|null>>
     */
    private function fetchAllAssoc(Select $select): array
    {
        $result = $this->connection->prepareSelect($select)->executeQuery();
        $rows = [];
        while (($row = $result->fetchAssoc()) !== false) {
            $rows[] = $row;
        }

        return $rows;
    }
}
