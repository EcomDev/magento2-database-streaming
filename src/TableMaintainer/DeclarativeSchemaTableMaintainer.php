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

namespace EcomDev\DatabaseStreaming\TableMaintainer;

use EcomDev\DatabaseStreaming\Exception\TableSchemaNotFoundException;
use EcomDev\DatabaseStreaming\TableMaintainer;
use Magento\Framework\Setup\Declaration\Schema\Db\DbSchemaWriterInterface;
use Magento\Framework\Setup\Declaration\Schema\Db\DefinitionAggregator;
use Magento\Framework\Setup\Declaration\Schema\Db\StatementAggregatorFactory;
use Magento\Framework\Setup\Declaration\Schema\Dto\Constraints\Reference;
use Magento\Framework\Setup\Declaration\Schema\Dto\Table;
use Magento\Framework\Setup\Declaration\Schema\SchemaConfigInterface;

class DeclarativeSchemaTableMaintainer implements TableMaintainer
{
    public function __construct(
        private readonly SchemaConfigInterface $schemaConfig,
        private readonly DbSchemaWriterInterface $schemaWriter,
        private readonly StatementAggregatorFactory $aggregatorFactory,
        private readonly DefinitionAggregator $definitionBuilder,
        private readonly TableOperations $tableOperations,
        private readonly string $connectionName
    ) {
    }

    public function createTableLike(string $originalTable): string
    {
        $schemaTable = $this->schemaConfig->getDeclarationConfig()->getTableByName($originalTable);

        if (!$schemaTable instanceof Table) {
            throw TableSchemaNotFoundException::notDeclared($originalTable);
        }

        $resolvedOriginal = $this->tableOperations->resolveTable($originalTable, $this->connectionName);
        $newTable = $this->tableOperations->temporaryTableName($resolvedOriginal, 'tmp', $this->connectionName);

        $constraints = array_filter(
            $schemaTable->getConstraints(),
            static fn (object $constraint): bool => !$constraint instanceof Reference
        );

        $definitions = [];
        foreach ([...$schemaTable->getColumns(), ...$schemaTable->getIndexes(), ...$constraints] as $element) {
            $definitions[$element->getType() . $element->getName()] = $this->definitionBuilder->toDefinition($element);
        }

        $statementAggregator = $this->aggregatorFactory->create();
        $statementAggregator->addStatements(
            [
                $this->schemaWriter->createTable(
                    $newTable,
                    $this->connectionName,
                    $definitions,
                    $schemaTable->getDiffSensitiveParams()
                ),
            ]
        );

        $this->schemaWriter->compile($statementAggregator, false);

        return $newTable;
    }

    public function switchTable(string $originalTable, string $newTable): void
    {
        $this->tableOperations->switchTable($originalTable, $newTable, $this->connectionName);
    }

    public function dropTable(string $tableName): void
    {
        $this->tableOperations->dropTable($tableName, $this->connectionName);
    }
}
