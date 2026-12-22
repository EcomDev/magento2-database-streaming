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

namespace EcomDev\DatabaseStreaming\Integration\TableMaintainer;

use EcomDev\DatabaseStreaming\Integration\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\TableMaintainer\LikeTableMaintainer;
use EcomDev\DatabaseStreaming\TableMaintainerBuilder;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\Magento2TestEssentials\SchemaUtility;
use EcomDev\TestContainers\MagentoData\DbContainer;
use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class LikeTableMaintainerTest extends TestCase
{
    private const array PRICE_COLUMNS = ['entity_id', 'website_id', 'price', 'final_price'];

    private static ?DbContainer $container = null;

    private DatabaseUtility $database;

    private SchemaUtility $schemaUtility;

    private TableMaintainerBuilder $builder;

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
            DatabaseConfiguration::new(DatabaseContainerFactory::deploymentConfig(self::$container))
        );
        $this->database = DatabaseUtility::create($objectManager);
        $this->schemaUtility = SchemaUtility::create($objectManager);
        $this->builder = $objectManager->create(TableMaintainerBuilder::class);
        $objectManager->get(ResourceConnection::class)
            ->getConnection()
            ->truncateTable('ecomdev_data_streaming_price_index');
    }

    #[Test]
    public function builderCreatesStatelessLikeTableMaintainerWithoutAutoCleanup(): void
    {
        $maintainer = $this->builder
            ->withDeclarativeSchema()
            ->withoutDeclarativeSchema()
            ->withoutAutoCleanup()
            ->build();

        $this->assertInstanceOf(LikeTableMaintainer::class, $maintainer);
    }

    #[Test]
    public function createsMySqlSafeTemporaryTableMatchingSourceStructure(): void
    {
        $maintainer = $this->builder->withoutAutoCleanup()->build();

        $temporaryTable = $maintainer->createTableLike('ecomdev_data_streaming_price_index');

        $this->assertTrue($this->database->isTableExists($temporaryTable));
        $this->assertLessThanOrEqual(64, strlen($temporaryTable));
        $this->assertArrayHasKey('final_price', $this->schemaUtility->tableColumns($temporaryTable));
    }

    #[Test]
    public function swapsTemporaryTableAtomically(): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_price_index',
            self::PRICE_COLUMNS,
            [[1, 1, '10.0000', '10.0000']]
        );
        $maintainer = $this->builder->withoutAutoCleanup()->build();
        $temporaryTable = $maintainer->createTableLike('ecomdev_data_streaming_price_index');
        $this->database->populateTable($temporaryTable, self::PRICE_COLUMNS, [[2, 1, '50.0000', '45.0000']]);

        $maintainer->switchTable('ecomdev_data_streaming_price_index', $temporaryTable);

        $this->assertFalse($this->database->isTableExists($temporaryTable));
        $this->assertEquals(
            [[2, 1, '50.0000', '45.0000']],
            $this->database->tableData(
                'ecomdev_data_streaming_price_index',
                self::PRICE_COLUMNS,
                order: ['entity_id ASC']
            )
        );
    }

    #[Test]
    public function renamesTemporaryTableDirectlyWhenTargetTableDoesNotExist(): void
    {
        $maintainer = $this->builder->build();
        $targetTable = 'ecomdev_data_streaming_price_index_new_target';
        $temporaryTable = $maintainer->createTableLike('ecomdev_data_streaming_price_index');
        $this->database->populateTable($temporaryTable, self::PRICE_COLUMNS, [[9, 1, '19.0000', '17.0000']]);

        $maintainer->switchTable($targetTable, $temporaryTable);

        $this->assertFalse($this->database->isTableExists($temporaryTable));
        $this->assertTrue($this->database->isTableExists($targetTable));
        $this->assertEquals(
            [[9, 1, '19.0000', '17.0000']],
            $this->database->tableData($targetTable, self::PRICE_COLUMNS, order: ['entity_id ASC'])
        );
    }
}
