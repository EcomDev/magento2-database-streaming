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

namespace EcomDev\DatabaseStreaming\StreamQuery;

use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\Connection\RecordingConnection;
use EcomDev\DatabaseStreaming\ConnectionPoolBuilder;
use EcomDev\DatabaseStreaming\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\DatabaseStreaming\QueryResult;
use EcomDev\DatabaseStreaming\StreamQuery;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class PaddedSelectStreamQueryTest extends TestCase
{
    private static ?DbContainer $container = null;

    private static ?ObjectManager $objectManager = null;

    public static function setUpBeforeClass(): void
    {
        self::$container = DatabaseContainerFactory::createWithSchema();
        self::$objectManager = ObjectManager::new()->withConfiguration(
            DatabaseConfiguration::new(DatabaseContainerFactory::deploymentConfig(self::$container)),
            StreamingConfiguration::new()
        );

        $rows = [];
        for ($id = 1; $id <= 140; $id++) {
            $rows[] = [$id, sprintf('sku-%d', $id), $id % 2 === 0 ? 'simple' : 'bundle'];
        }

        DatabaseUtility::create(self::$objectManager)->populateTable(
            'ecomdev_data_streaming_entity',
            ['entity_id', 'sku', 'type_id'],
            $rows
        );
    }

    public static function tearDownAfterClass(): void
    {
        self::$objectManager = null;
        self::$container = null;
    }

    #[Test]
    public function executesRangeQueryWithInclusiveBounds(): void
    {
        $query = $this->createQuery();

        $rows = $this->fetchAllAssoc($query->executeRange(10, 12));

        $this->assertSame(
            [
                ['entity_id' => 10, 'sku' => 'sku-10'],
                ['entity_id' => 11, 'sku' => 'sku-11'],
                ['entity_id' => 12, 'sku' => 'sku-12'],
            ],
            $rows
        );
    }

    #[Test]
    public function executesInQueryWithSinglePrimaryKey(): void
    {
        $query = $this->createQuery();

        $rows = $this->fetchAllAssoc($query->executeIn([42]));

        $this->assertSame([['entity_id' => 42, 'sku' => 'sku-42']], $rows);
    }

    #[Test]
    public function executesInQueryWithNonPowerOfTwoPrimaryKeysWithoutDuplicates(): void
    {
        $query = $this->createQuery();

        $rows = $this->fetchAllAssoc($query->executeIn([10, 20, 30]));

        $this->assertSame(
            [
                ['entity_id' => 10, 'sku' => 'sku-10'],
                ['entity_id' => 20, 'sku' => 'sku-20'],
                ['entity_id' => 30, 'sku' => 'sku-30'],
            ],
            $rows
        );
    }

    #[Test]
    public function executesInQueryAbovePowerOfTwoCap(): void
    {
        $ids = range(1, 130);
        $query = $this->createQuery();

        $rows = $this->fetchAllAssoc($query->executeIn($ids));

        $this->assertThat(
            $rows,
            $this->logicalAnd(
                $this->countOf(130),
                $this->containsIdentical(['entity_id' => 1, 'sku' => 'sku-1']),
                $this->containsIdentical(['entity_id' => 130, 'sku' => 'sku-130'])
            )
        );
    }

    #[Test]
    #[TestWith([1, 1])]
    #[TestWith([2, 2])]
    #[TestWith([3, 4])]
    #[TestWith([4, 4])]
    #[TestWith([5, 8])]
    #[TestWith([9, 16])]
    #[TestWith([17, 32])]
    #[TestWith([33, 64])]
    #[TestWith([65, 128])]
    #[TestWith([128, 128])]
    #[TestWith([129, 129])]
    #[TestWith([130, 130])]
    public function padsInQueryToNextPowerOfTwoCappedAtMax(int $inputSize, int $expectedPlaceholders): void
    {
        $connection = new RecordingConnection($this->createConnection());
        $query = $this->createQuery($connection);

        $this->fetchAllAssoc($query->executeIn(range(1, $inputSize)));

        $this->assertSame($expectedPlaceholders, substr_count($connection->preparedQueries()[0], '?'));
    }

    #[Test]
    public function reusesPreparedStatementWithinSamePaddingBucket(): void
    {
        $connection = new RecordingConnection($this->createConnection());
        $query = $this->createQuery($connection);

        $this->fetchAllAssoc($query->executeIn([1, 2, 3]));
        $this->fetchAllAssoc($query->executeIn([1, 2, 3, 4]));

        $this->assertCount(1, $connection->preparedQueries());
    }

    #[Test]
    public function preparesSeparateStatementsAcrossDifferentPaddingBuckets(): void
    {
        $connection = new RecordingConnection($this->createConnection());
        $query = $this->createQuery($connection);

        $this->fetchAllAssoc($query->executeIn([1, 2, 3]));
        $this->fetchAllAssoc($query->executeIn([1, 2, 3, 4, 5]));

        $this->assertCount(2, $connection->preparedQueries());
    }

    private function createQuery(?Connection $connection = null): StreamQuery
    {
        $connection ??= $this->createConnection();

        return self::$objectManager->create(PaddedSelectStreamQueryFactory::class)->create(
            $connection,
            $this->createBaseSelect($connection),
            'entity_id'
        );
    }

    private function createConnection(): Connection
    {
        return self::$objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();
    }

    private function createBaseSelect(Connection $connection): Select
    {
        return $connection->select()
            ->from($connection->tableName('ecomdev_data_streaming_entity'), ['entity_id', 'sku'])
            ->order('entity_id ASC');
    }

    /**
     * Collects all associative rows from a query result
     *
     * @return list<array<string, scalar|null>>
     */
    private function fetchAllAssoc(QueryResult $result): array
    {
        $rows = [];
        while (($row = $result->fetchAssoc()) !== false) {
            $rows[] = $row;
        }

        return $rows;
    }
}
