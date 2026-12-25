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
use EcomDev\DatabaseStreaming\Exception\InvalidPlaceholderCountException;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\SelectConfiguration;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\SelectFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SelectInTest extends TestCase
{
    private SelectIn $selectIn;

    private Select $select;

    protected function setUp(): void
    {
        $objectManager = ObjectManager::new()->withConfiguration(SelectConfiguration::new());
        $this->selectIn = new SelectIn(new IdentifierQuoter());
        $this->select = $objectManager->get(SelectFactory::class)
            ->create($objectManager->get(Mysql::class))
            ->from(['e' => 'ecomdev_data_streaming_entity'], ['entity_id', 'sku'])
            ->order('e.entity_id ASC');
    }

    #[Test]
    #[DataProvider('placeholderCases')]
    public function appendsInPlaceholderConditionPreservingOriginalSelect(
        string $column,
        int $count,
        string $expectedCondition
    ): void {
        $originalSql = (string)$this->select->assemble();

        $filtered = $this->selectIn->apply($this->select, $column, $count);

        $this->assertSame($originalSql, (string)$this->select->assemble());
        $this->assertStringContainsString($expectedCondition, (string)$filtered->assemble());
        $this->assertStringContainsString('ORDER BY `e`.`entity_id` ASC', (string)$filtered->assemble());
    }

    /**
     * Provides column and placeholder count cases for SelectIn
     *
     * @return iterable<string, array{string, int, string}>
     */
    public static function placeholderCases(): iterable
    {
        yield 'single placeholder on simple column' => ['entity_id', 1, 'WHERE (`entity_id` IN (?))'];
        yield 'multiple placeholders on qualified column' => [
            'e.entity_id',
            3,
            'WHERE (`e`.`entity_id` IN (?,?,?))',
        ];
    }

    #[Test]
    #[DataProvider('nonPositiveCounts')]
    public function rejectsNonPositivePlaceholderCount(int $count): void
    {
        $this->expectExceptionObject(InvalidPlaceholderCountException::forIn($count));

        $this->selectIn->apply($this->select, 'entity_id', $count);
    }

    /**
     * Provides invalid non-positive placeholder counts
     *
     * @return iterable<string, array{int}>
     */
    public static function nonPositiveCounts(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-2];
    }

    #[Test]
    public function rejectsEmptyColumn(): void
    {
        $this->expectExceptionObject(EmptyIdentifierException::emptyIdentifier());

        $this->selectIn->apply($this->select, '', 2);
    }
}
