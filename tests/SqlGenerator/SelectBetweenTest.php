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

namespace EcomDev\DatabaseStreaming\SqlGenerator;

use EcomDev\DatabaseStreaming\Exception\EmptyIdentifierException;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\SelectConfiguration;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\SelectFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SelectBetweenTest extends TestCase
{
    private SelectBetween $selectBetween;

    private Select $select;

    protected function setUp(): void
    {
        $objectManager = ObjectManager::new()->withConfiguration(SelectConfiguration::new());
        $this->selectBetween = new SelectBetween(new IdentifierQuoter());
        $this->select = $objectManager->get(SelectFactory::class)
            ->create($objectManager->get(Mysql::class))
            ->from(['e' => 'ecomdev_data_streaming_entity'], ['entity_id', 'sku'])
            ->order('e.entity_id ASC');
    }

    #[Test]
    #[DataProvider('columnCases')]
    public function appendsBetweenConditionPreservingOriginalSelect(
        string $column,
        string $expectedCondition
    ): void {
        $originalSql = (string)$this->select->assemble();

        $filtered = $this->selectBetween->apply($this->select, $column);

        $this->assertSame($originalSql, (string)$this->select->assemble());
        $this->assertStringContainsString($expectedCondition, (string)$filtered->assemble());
        $this->assertStringContainsString('ORDER BY `e`.`entity_id` ASC', (string)$filtered->assemble());
    }

    /**
     * Provides column identifier cases for SelectBetween
     *
     * @return iterable<string, array{string, string}>
     */
    public static function columnCases(): iterable
    {
        yield 'simple column' => ['entity_id', 'WHERE (`entity_id` BETWEEN ? AND ?)'];
        yield 'qualified column' => ['e.entity_id', 'WHERE (`e`.`entity_id` BETWEEN ? AND ?)'];
    }

    #[Test]
    public function rejectsEmptyColumn(): void
    {
        $this->expectExceptionObject(EmptyIdentifierException::emptyIdentifier());

        $this->selectBetween->apply($this->select, '');
    }
}
