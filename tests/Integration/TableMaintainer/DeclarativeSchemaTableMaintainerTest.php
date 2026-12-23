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

use EcomDev\DatabaseStreaming\Exception\TableSchemaNotFoundException;
use EcomDev\DatabaseStreaming\Integration\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\DatabaseStreaming\TableMaintainer;
use EcomDev\DatabaseStreaming\TableMaintainer\AutoCleanupTableMaintainer;
use EcomDev\DatabaseStreaming\TableMaintainer\DeclarativeSchemaTableMaintainer;
use EcomDev\DatabaseStreaming\TableMaintainer\DeclarativeSchemaTableMaintainerBuilder;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\Magento2TestEssentials\ObjectManager\SchemaConfiguration;
use EcomDev\Magento2TestEssentials\Schema\FileContentResolver;
use EcomDev\Magento2TestEssentials\SchemaUtility;
use EcomDev\TestContainers\MagentoData\DbContainer;
use Magento\Framework\Config\FileResolverInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class DeclarativeSchemaTableMaintainerTest extends TestCase
{
    private static ?DbContainer $container = null;

    private DatabaseUtility $database;

    private SchemaUtility $schemaUtility;

    private DeclarativeSchemaTableMaintainerBuilder $builder;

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
        $declarativeXml = (string)file_get_contents(__DIR__ . '/../schema/declarative_schema.xml');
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

        $objectManager = ObjectManager::new()
            ->withObject(FileResolverInterface::class, new FileContentResolver([$declarativeXml]))
            ->withConfiguration(
                DatabaseConfiguration::new($deploymentConfig)->withSharding('sales'),
                SchemaConfiguration::new(),
                StreamingConfiguration::new()
            );

        $this->database = DatabaseUtility::create($objectManager);
        $this->schemaUtility = SchemaUtility::create($objectManager);
        $this->builder = $objectManager->create(DeclarativeSchemaTableMaintainerBuilder::class);
        $this->maintainer = $this->builder->withoutAutoCleanup()->build();
    }

    #[Test]
    public function builderCreatesDeclarativeSchemaMaintainerWithAndWithoutAutoCleanup(): void
    {
        $default = $this->builder->build();
        $stateless = $this->builder->withoutAutoCleanup()->build();

        $this->assertInstanceOf(AutoCleanupTableMaintainer::class, $default);
        $this->assertInstanceOf(DeclarativeSchemaTableMaintainer::class, $stateless);
    }

    #[Test]
    public function createsTemporaryTableWithoutForeignKeys(): void
    {
        $temporaryTable = $this->maintainer->createTableLike('ecomdev_data_streaming_decl_index');

        $this->assertTrue($this->database->isTableExists($temporaryTable));
        $this->assertArrayHasKey('price', $this->schemaUtility->tableColumns($temporaryTable));
        $this->assertArrayHasKey(
            'ECOMDEV_DATA_STREAMING_DECL_INDEX_WEBSITE_ID',
            $this->schemaUtility->tableIndexes($temporaryTable)
        );
        $this->assertSame([], $this->schemaUtility->tableForeignKeys($temporaryTable));
    }

    #[Test]
    public function swapsTemporaryTableIntoTarget(): void
    {
        $temporaryTable = $this->maintainer->createTableLike('ecomdev_data_streaming_decl_index');
        $this->database->populateTable($temporaryTable, ['entity_id', 'website_id', 'price'], [[5, 1, '12.5000']]);

        $this->maintainer->switchTable('ecomdev_data_streaming_decl_index', $temporaryTable);

        $this->assertFalse($this->database->isTableExists($temporaryTable));
        $this->assertTrue($this->database->isTableExists('ecomdev_data_streaming_decl_index'));
        $this->assertEquals(
            [[5, 1, '12.5000']],
            $this->database->tableData(
                'ecomdev_data_streaming_decl_index',
                ['entity_id', 'website_id', 'price'],
                order: ['entity_id ASC']
            )
        );
    }

    #[Test]
    public function dropsTable(): void
    {
        $temporaryTable = $this->maintainer->createTableLike('ecomdev_data_streaming_decl_index');

        $this->maintainer->dropTable($temporaryTable);

        $this->assertFalse($this->database->isTableExists($temporaryTable));
    }

    #[Test]
    public function operatesOnConfiguredShardedConnectionName(): void
    {
        $maintainer = $this->builder->withConnectionName('sales')->build();
        $temporaryTable = $maintainer->createTableLike('ecomdev_data_streaming_decl_index');

        $this->assertTrue($this->database->isTableExists($temporaryTable));
    }

    #[Test]
    public function rejectsUndeclaredTable(): void
    {
        $this->expectExceptionObject(TableSchemaNotFoundException::notDeclared('non_existent_declared_table'));

        $this->maintainer->createTableLike('non_existent_declared_table');
    }
}
