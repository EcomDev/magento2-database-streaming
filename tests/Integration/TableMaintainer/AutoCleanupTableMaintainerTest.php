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
use EcomDev\DatabaseStreaming\TableMaintainer\LikeTableMaintainerBuilder;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class AutoCleanupTableMaintainerTest extends TestCase
{
    private static ?DbContainer $container = null;

    private DatabaseUtility $database;

    private LikeTableMaintainerBuilder $builder;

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
        $this->builder = $objectManager->create(LikeTableMaintainerBuilder::class);
    }

    #[Test]
    public function dropsOnlyUnswappedTablesOnDestruct(): void
    {
        $maintainer = $this->builder->build();
        $swapped = $maintainer->createTableLike('ecomdev_data_streaming_price_index');
        $abandoned = $maintainer->createTableLike('ecomdev_data_streaming_price_index');
        $maintainer->switchTable('ecomdev_data_streaming_price_index', $swapped);

        unset($maintainer);

        $this->assertFalse($this->database->isTableExists($abandoned));
        $this->assertTrue($this->database->isTableExists('ecomdev_data_streaming_price_index'));
    }

    #[Test]
    public function dropsTableExplicitlyAndUnregistersItFromAutoCleanup(): void
    {
        $maintainer = $this->builder->build();
        $temporaryTable = $maintainer->createTableLike('ecomdev_data_streaming_price_index');

        $maintainer->dropTable($temporaryTable);
        unset($maintainer);

        $this->assertFalse($this->database->isTableExists($temporaryTable));
    }
}
