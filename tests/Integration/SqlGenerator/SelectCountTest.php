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
use EcomDev\DatabaseStreaming\SqlGenerator\SelectCount;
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
class SelectCountTest extends TestCase
{
    private static ?DbContainer $container = null;

    private SelectCount $selectCount;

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
                [1, 'sku-1', 'simple'],
                [2, 'sku-2', 'bundle'],
                [3, 'sku-3', 'simple'],
                [4, 'sku-4', 'bundle'],
            ]
        );
        $database->populateTable(
            'ecomdev_data_streaming_attribute',
            ['value_id', 'entity_id', 'store_id', 'value'],
            [
                [1, 1, 0, 'v1'],
                [2, 1, 1, 'v2'],
                [3, 2, 0, 'v3'],
                [4, 3, 0, 'v4'],
                [5, 3, 1, 'v5'],
            ]
        );

        $this->selectCount = new SelectCount(new IdentifierQuoter());
        $this->connectionPool = $objectManager->create(ConnectionPoolBuilder::class)->build();
        $this->connection = $this->connectionPool->acquire();
    }

    protected function tearDown(): void
    {
        $this->connectionPool->release($this->connection);
    }

    #[Test]
    public function countsAllRowsMatchingSelect(): void
    {
        $select = $this->connection->select()->from('ecomdev_data_streaming_entity');

        $countSelect = $this->selectCount->build($select, 'entity_id');

        $this->assertSame(['total' => 4], $this->fetchAssoc($countSelect));
    }

    #[Test]
    public function returnsZeroWhenNoRowsMatch(): void
    {
        $select = $this->connection->select()
            ->from('ecomdev_data_streaming_entity')
            ->where('type_id = ?', 'virtual');

        $countSelect = $this->selectCount->build($select, 'entity_id');

        $this->assertSame(['total' => 0], $this->fetchAssoc($countSelect));
    }

    #[Test]
    public function preservesWhereFilterWhenCounting(): void
    {
        $select = $this->connection->select()
            ->from(['e' => 'ecomdev_data_streaming_entity'])
            ->where('e.type_id = ?', 'bundle');

        $countSelect = $this->selectCount->build($select, 'e.entity_id');

        $this->assertSame(['total' => 2], $this->fetchAssoc($countSelect));
    }

    #[Test]
    public function countsDistinctPrimaryKeysOnOneToManyJoin(): void
    {
        $select = $this->connection->select()
            ->from(['e' => 'ecomdev_data_streaming_entity'], ['e.entity_id'])
            ->join(['a' => 'ecomdev_data_streaming_attribute'], 'a.entity_id = e.entity_id', []);

        $countSelect = $this->selectCount->build($select, 'e.entity_id');

        $this->assertSame(['total' => 3], $this->fetchAssoc($countSelect));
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

        $countSelect = $this->selectCount->build($select, 'e.entity_id');

        $this->assertSame($originalSql, (string)$select->assemble());
        $this->assertSame(['total' => 4], $this->fetchAssoc($countSelect));
    }

    #[Test]
    public function rejectsEmptyPrimaryKey(): void
    {
        $select = $this->connection->select()->from('ecomdev_data_streaming_entity');

        $this->expectExceptionObject(EmptyIdentifierException::emptyIdentifier());

        $this->selectCount->build($select, '');
    }

    /**
     * Executes a count Select and returns its single associative row
     *
     * @return array<string, scalar|null>|false
     */
    private function fetchAssoc(Select $select): array|false
    {
        return $this->connection->prepareSelect($select)->executeQuery()->fetchAssoc();
    }
}
