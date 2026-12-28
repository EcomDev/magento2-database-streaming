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
use EcomDev\DatabaseStreaming\Exception\ActiveReaderException;
use EcomDev\DatabaseStreaming\Exception\EmptyIdentifierException;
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
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class SelectStreamQueryTest extends TestCase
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
        DatabaseUtility::create(self::$objectManager)->populateTable(
            'ecomdev_data_streaming_entity',
            ['entity_id', 'sku', 'type_id'],
            [
                [10, 'sku-10', 'simple'],
                [20, 'sku-20', 'simple'],
                [30, 'sku-30', 'bundle'],
                [40, 'sku-40', 'bundle'],
            ]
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

        $rows = $this->fetchAllAssoc($query->executeRange(20, 30));

        $this->assertSame(
            [
                ['entity_id' => 20, 'sku' => 'sku-20'],
                ['entity_id' => 30, 'sku' => 'sku-30'],
            ],
            $rows
        );
    }

    #[Test]
    public function executesRangeQueryRepeatedlyWithDifferentBounds(): void
    {
        $query = $this->createQuery();

        $this->fetchAllAssoc($query->executeRange(10, 20));
        $rows = $this->fetchAllAssoc($query->executeRange(30, 40));

        $this->assertSame(
            [
                ['entity_id' => 30, 'sku' => 'sku-30'],
                ['entity_id' => 40, 'sku' => 'sku-40'],
            ],
            $rows
        );
    }

    #[Test]
    public function reusesPreparedStatementForRepeatedRangeQueries(): void
    {
        $connection = new RecordingConnection($this->createConnection());
        $query = $this->createQuery($connection);

        $this->fetchAllAssoc($query->executeRange(10, 20));
        $this->fetchAllAssoc($query->executeRange(30, 40));

        $this->assertCount(1, $connection->preparedQueries());
    }

    #[Test]
    public function executesRangeQueryWithQualifiedPrimaryKeyAndExistingFilter(): void
    {
        $connection = $this->createConnection();
        $select = $connection->select()
            ->from(['entity' => $connection->tableName('ecomdev_data_streaming_entity')], ['entity_id', 'sku'])
            ->where('entity.type_id = ?', 'simple')
            ->order('entity.entity_id ASC');
        $query = $this->createQuery($connection, $select, 'entity.entity_id');

        $rows = $this->fetchAllAssoc($query->executeRange(10, 40));

        $this->assertSame(
            [
                ['entity_id' => 10, 'sku' => 'sku-10'],
                ['entity_id' => 20, 'sku' => 'sku-20'],
            ],
            $rows
        );
    }

    #[Test]
    public function returnsEmptyResultWhenRangeMatchesNoRows(): void
    {
        $query = $this->createQuery();

        $rows = $this->fetchAllAssoc($query->executeRange(100, 200));

        $this->assertSame([], $rows);
    }

    #[Test]
    public function executesInQueryWithExactPrimaryKeys(): void
    {
        $query = $this->createQuery();

        $rows = $this->fetchAllAssoc($query->executeIn([10, 30]));

        $this->assertSame(
            [
                ['entity_id' => 10, 'sku' => 'sku-10'],
                ['entity_id' => 30, 'sku' => 'sku-30'],
            ],
            $rows
        );
    }

    #[Test]
    public function executesInQueryRepeatedlyWithSameBatchSize(): void
    {
        $query = $this->createQuery();

        $this->fetchAllAssoc($query->executeIn([10, 20]));
        $rows = $this->fetchAllAssoc($query->executeIn([30, 40]));

        $this->assertSame(
            [
                ['entity_id' => 30, 'sku' => 'sku-30'],
                ['entity_id' => 40, 'sku' => 'sku-40'],
            ],
            $rows
        );
    }

    #[Test]
    public function executesInQueryAfterDifferentBatchSize(): void
    {
        $query = $this->createQuery();

        $this->fetchAllAssoc($query->executeIn([10, 20]));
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
    public function reusesPreparedStatementForSameInBatchSize(): void
    {
        $connection = new RecordingConnection($this->createConnection());
        $query = $this->createQuery($connection);

        $this->fetchAllAssoc($query->executeIn([10, 20]));
        $this->fetchAllAssoc($query->executeIn([30, 40]));

        $this->assertCount(1, $connection->preparedQueries());
    }

    #[Test]
    public function preparesSeparateStatementsForDifferentInBatchSizes(): void
    {
        $connection = new RecordingConnection($this->createConnection());
        $query = $this->createQuery($connection);

        $this->fetchAllAssoc($query->executeIn([10, 20]));
        $this->fetchAllAssoc($query->executeIn([10, 20, 30]));

        $this->assertCount(2, $connection->preparedQueries());
    }

    #[Test]
    public function executesInQueryWithQualifiedPrimaryKeyAndExistingFilter(): void
    {
        $connection = $this->createConnection();
        $select = $connection->select()
            ->from(['entity' => $connection->tableName('ecomdev_data_streaming_entity')], ['entity_id', 'sku'])
            ->where('entity.type_id = ?', 'simple')
            ->order('entity.entity_id ASC');
        $query = $this->createQuery($connection, $select, 'entity.entity_id');

        $rows = $this->fetchAllAssoc($query->executeIn([10, 30]));

        $this->assertSame([['entity_id' => 10, 'sku' => 'sku-10']], $rows);
    }

    #[Test]
    public function doesNotMutateCallerSelect(): void
    {
        $connection = $this->createConnection();
        $baseSelect = $this->createBaseSelect($connection);
        $originalSql = (string)$baseSelect->assemble();
        $query = $this->createQuery($connection, $baseSelect);

        $this->fetchAllAssoc($query->executeRange(10, 20));
        $this->fetchAllAssoc($query->executeIn([10, 30]));

        $this->assertSame($originalSql, (string)$baseSelect->assemble());
    }

    #[Test]
    public function rejectsEmptyPrimaryKeyIdentifier(): void
    {
        $this->expectExceptionObject(EmptyIdentifierException::emptyIdentifier());

        $this->createQuery(primaryKey: '');
    }

    #[Test]
    public function throwsWhenExecutingWhilePreviousResultIsOpen(): void
    {
        $query = $this->createQuery();
        $openResult = $query->executeRange(10, 20);

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $query->executeIn([10]);
    }

    private function createQuery(
        ?Connection $connection = null,
        ?Select $select = null,
        string $primaryKey = 'entity_id'
    ): StreamQuery {
        $connection ??= $this->createConnection();

        return self::$objectManager->create(SelectStreamQueryFactory::class)->create(
            $connection,
            $select ?? $this->createBaseSelect($connection),
            $primaryKey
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
