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
use EcomDev\DatabaseStreaming\Integration\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\DatabaseStreaming\SqlGenerator\IdentifierQuoter;
use EcomDev\DatabaseStreaming\SqlGenerator\SelectPrimaryKey;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class SelectPrimaryKeyTest extends TestCase
{
    private static ?DbContainer $container = null;

    private SelectPrimaryKey $selectPrimaryKey;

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
        $database->populateTable(
            'ecomdev_data_streaming_entity',
            ['entity_id', 'sku', 'type_id'],
            [
                [30, 'sku-3', 'bundle'],
                [10, 'sku-1', 'simple'],
                [40, 'sku-4', 'bundle'],
                [20, 'sku-2', 'simple'],
            ]
        );
        $database->populateTable(
            'ecomdev_data_streaming_attribute',
            ['value_id', 'entity_id', 'store_id', 'value'],
            [
                [1, 30, 0, 'v4'],
                [2, 10, 0, 'v1'],
                [3, 10, 1, 'v2'],
                [4, 20, 0, 'v3'],
                [5, 30, 1, 'v5'],
            ]
        );

        $this->selectPrimaryKey = new SelectPrimaryKey(new IdentifierQuoter());
        $this->connectionPool = $objectManager->create(ConnectionPoolBuilder::class)->build();
        $this->connection = $this->connectionPool->acquire();
    }

    protected function tearDown(): void
    {
        $this->connectionPool->release($this->connection);
    }

    #[Test]
    public function returnsPrimaryKeysInAscendingOrder(): void
    {
        $select = $this->connection->select()->from('ecomdev_data_streaming_entity');

        $primaryKeySelect = $this->selectPrimaryKey->build($select, 'entity_id');

        $this->assertSame(
            [
                ['primary_key' => 10],
                ['primary_key' => 20],
                ['primary_key' => 30],
                ['primary_key' => 40],
            ],
            $this->fetchAllAssoc($primaryKeySelect)
        );
    }

    #[Test]
    public function returnsEmptyResultWhenNoRowsMatch(): void
    {
        $select = $this->connection->select()
            ->from('ecomdev_data_streaming_entity')
            ->where('type_id = ?', 'virtual');

        $primaryKeySelect = $this->selectPrimaryKey->build($select, 'entity_id');

        $this->assertSame([], $this->fetchAllAssoc($primaryKeySelect));
    }

    #[Test]
    public function preservesWhereFilter(): void
    {
        $select = $this->connection->select()
            ->from(['e' => 'ecomdev_data_streaming_entity'])
            ->where('e.type_id = ?', 'bundle');

        $primaryKeySelect = $this->selectPrimaryKey->build($select, 'e.entity_id');

        $this->assertSame(
            [
                ['primary_key' => 30],
                ['primary_key' => 40],
            ],
            $this->fetchAllAssoc($primaryKeySelect)
        );
    }

    #[Test]
    public function deduplicatesPrimaryKeysOnOneToManyJoin(): void
    {
        $select = $this->connection->select()
            ->from(['e' => 'ecomdev_data_streaming_entity'], ['e.entity_id'])
            ->join(['a' => 'ecomdev_data_streaming_attribute'], 'a.entity_id = e.entity_id', []);

        $primaryKeySelect = $this->selectPrimaryKey->build($select, 'e.entity_id');

        $this->assertSame(
            [
                ['primary_key' => 10],
                ['primary_key' => 20],
                ['primary_key' => 30],
            ],
            $this->fetchAllAssoc($primaryKeySelect)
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

        $primaryKeySelect = $this->selectPrimaryKey->build($select, 'e.entity_id');

        $this->assertSame($originalSql, (string)$select->assemble());
        $this->assertSame(
            [
                ['primary_key' => 10],
                ['primary_key' => 20],
                ['primary_key' => 30],
                ['primary_key' => 40],
            ],
            $this->fetchAllAssoc($primaryKeySelect)
        );
    }

    #[Test]
    public function rejectsEmptyPrimaryKey(): void
    {
        $select = $this->connection->select()->from('ecomdev_data_streaming_entity');

        $this->expectExceptionObject(EmptyIdentifierException::emptyIdentifier());

        $this->selectPrimaryKey->build($select, '');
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
