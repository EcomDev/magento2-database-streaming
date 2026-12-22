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
use EcomDev\DatabaseStreaming\ConnectionPoolBuilder;
use EcomDev\DatabaseStreaming\Exception\EmptyIdentifierException;
use EcomDev\DatabaseStreaming\Exception\InvalidFilterValueException;
use EcomDev\DatabaseStreaming\Integration\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\DatabaseStreaming\SqlGenerator\IdentifierQuoter;
use EcomDev\DatabaseStreaming\SqlGenerator\SelectFilter;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class SelectFilterTest extends TestCase
{
    private static ?DbContainer $container = null;

    private SelectFilter $selectFilter;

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
        $this->selectFilter = new SelectFilter(new IdentifierQuoter());
        $this->connection = $objectManager->create(ConnectionPoolBuilder::class)->build()->acquire();
    }

    /**
     * Verifies filter condition generation across string, int, null, single-item, and multi-item list values
     *
     * @param list<int|string>|int|string|null $value
     */
    #[Test]
    #[DataProvider('filterValues')]
    public function appliesFilterConditionToSelect(
        string $column,
        array|int|string|null $value,
        string $expectedWhere
    ): void {
        $select = $this->connection->select()->from('ecomdev_data_streaming_entity');

        $sql = (string)$this->selectFilter->apply($select, $column, $value)->assemble();

        $this->assertStringContainsString($expectedWhere, $sql);
    }

    /**
     * Provides column/value pairs and expected SQL WHERE fragments
     *
     * @return iterable<string, array{string, list<int|string>|int|string|null, string}>
     */
    public static function filterValues(): iterable
    {
        yield 'string scalar' => ['type_id', 'simple', "WHERE (`type_id` = 'simple')"];
        yield 'integer scalar' => ['entity_id', 2, 'WHERE (`entity_id` = 2)'];
        yield 'qualified column with null' => ['e.sku', null, 'WHERE (`e`.`sku` IS NULL)'];
        yield 'single string item array uses IN' => ['type_id', ['simple'], "WHERE (`type_id` IN ('simple'))"];
        yield 'single int item array uses IN' => ['entity_id', [42], 'WHERE (`entity_id` IN (42))'];
        yield 'multi-item int array uses IN' => ['entity_id', [10, 20], 'WHERE (`entity_id` IN (10, 20))'];
        yield 'multi-item string array uses IN' => [
            'e.type_id',
            ['simple', 'virtual'],
            "WHERE (`e`.`type_id` IN ('simple', 'virtual'))",
        ];
    }

    #[Test]
    public function doesNotMutateOriginalSelect(): void
    {
        $select = $this->connection->select()->from('ecomdev_data_streaming_entity');
        $originalSql = (string)$select->assemble();

        $filtered = $this->selectFilter->apply($select, 'type_id', 'simple');

        $this->assertSame($originalSql, (string)$select->assemble());
        $this->assertStringContainsString("WHERE (`type_id` = 'simple')", (string)$filtered->assemble());
    }

    #[Test]
    public function rejectsEmptyArrayFilterValue(): void
    {
        $select = $this->connection->select()->from('ecomdev_data_streaming_entity');

        $this->expectExceptionObject(InvalidFilterValueException::emptyValues());

        $this->selectFilter->apply($select, 'type_id', []);
    }

    #[Test]
    public function rejectsEmptyColumnIdentifier(): void
    {
        $select = $this->connection->select()->from('ecomdev_data_streaming_entity');

        $this->expectExceptionObject(EmptyIdentifierException::emptyIdentifier());

        $this->selectFilter->apply($select, '', 'simple');
    }
}
