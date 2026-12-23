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
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\DatabaseStreaming\TableMaintainer;
use EcomDev\DatabaseStreaming\TableMaintainer\AutoCleanupTableMaintainer;
use EcomDev\DatabaseStreaming\TableMaintainer\LikeTableMaintainer;
use EcomDev\DatabaseStreaming\TableMaintainer\LikeTableMaintainerBuilder;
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

    private LikeTableMaintainerBuilder $builder;

    private TableMaintainer $maintainer;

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
        $settings = self::$container->getConnectionSettings();
        $deploymentConfig = DatabaseContainerFactory::deploymentConfig(self::$container)
            ->withDatabaseConnection(
                $settings->host,
                $settings->user,
                $settings->password,
                $settings->database,
                'sales'
            )
            ->withResourceConnection('sales', 'sales');
        $objectManager = ObjectManager::new()->withConfiguration(
            DatabaseConfiguration::new($deploymentConfig)->withSharding('sales'),
            StreamingConfiguration::new()
        );
        $this->database = DatabaseUtility::create($objectManager);
        $this->schemaUtility = SchemaUtility::create($objectManager);
        $this->builder = $objectManager->create(LikeTableMaintainerBuilder::class);
        $this->maintainer = $this->builder->withoutAutoCleanup()->build();
        $objectManager->get(ResourceConnection::class)
            ->getConnection()
            ->truncateTable('ecomdev_data_streaming_price_index');
    }

    #[Test]
    public function builderCreatesLikeTableMaintainerWithAndWithoutAutoCleanup(): void
    {
        $default = $this->builder->build();
        $stateless = $this->builder->withoutAutoCleanup()->build();

        $this->assertInstanceOf(AutoCleanupTableMaintainer::class, $default);
        $this->assertInstanceOf(LikeTableMaintainer::class, $stateless);
    }

    #[Test]
    public function doesNotDropUnswappedTablesWhenAutoCleanupDisabled(): void
    {
        $maintainer = $this->builder->withoutAutoCleanup()->build();
        $abandoned = $maintainer->createTableLike('ecomdev_data_streaming_price_index');

        unset($maintainer);

        $this->assertTrue($this->database->isTableExists($abandoned));
    }

    #[Test]
    public function createsMySqlSafeTemporaryTableMatchingSourceStructure(): void
    {
        $temporaryTable = $this->maintainer->createTableLike('ecomdev_data_streaming_price_index');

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
        $temporaryTable = $this->maintainer->createTableLike('ecomdev_data_streaming_price_index');
        $this->database->populateTable($temporaryTable, self::PRICE_COLUMNS, [[2, 1, '50.0000', '45.0000']]);

        $this->maintainer->switchTable('ecomdev_data_streaming_price_index', $temporaryTable);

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
        $targetTable = 'ecomdev_data_streaming_price_index_new_target';
        $temporaryTable = $this->maintainer->createTableLike('ecomdev_data_streaming_price_index');
        $this->database->populateTable($temporaryTable, self::PRICE_COLUMNS, [[9, 1, '19.0000', '17.0000']]);

        $this->maintainer->switchTable($targetTable, $temporaryTable);

        $this->assertFalse($this->database->isTableExists($temporaryTable));
        $this->assertTrue($this->database->isTableExists($targetTable));
        $this->assertEquals(
            [[9, 1, '19.0000', '17.0000']],
            $this->database->tableData($targetTable, self::PRICE_COLUMNS, order: ['entity_id ASC'])
        );
    }

    #[Test]
    public function dropsTable(): void
    {
        $temporaryTable = $this->maintainer->createTableLike('ecomdev_data_streaming_price_index');

        $this->maintainer->dropTable($temporaryTable);

        $this->assertFalse($this->database->isTableExists($temporaryTable));
    }

    #[Test]
    public function operatesOnConfiguredShardedConnectionName(): void
    {
        $maintainer = $this->builder->withConnectionName('sales')->build();
        $temporaryTable = $maintainer->createTableLike('ecomdev_data_streaming_price_index');

        $this->assertTrue($this->database->isTableExists($temporaryTable));
    }
}
