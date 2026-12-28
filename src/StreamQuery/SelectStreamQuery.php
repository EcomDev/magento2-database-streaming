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

namespace EcomDev\DatabaseStreaming\StreamQuery;

use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\QueryResult;
use EcomDev\DatabaseStreaming\SqlGenerator\SelectBetween;
use EcomDev\DatabaseStreaming\SqlGenerator\SelectIn;
use EcomDev\DatabaseStreaming\Statement;
use EcomDev\DatabaseStreaming\StreamQuery;
use Magento\Framework\DB\Select;

use function count;

class SelectStreamQuery implements StreamQuery
{
    private ?Statement $rangeStatement = null;

    /**
     * @var array<int,Statement>
     */
    private array $inStatements = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly Select $select,
        private readonly string $primaryKey,
        private readonly SelectBetween $betweenGenerator,
        private readonly SelectIn $inGenerator
    ) {
    }

    public function executeRange(int $startId, int $endId): QueryResult
    {
        $this->rangeStatement ??= $this->connection->prepareSelect(
            $this->betweenGenerator->apply(
                $this->select,
                $this->primaryKey
            )
        );

        return $this->rangeStatement->executeQuery([$startId, $endId]);
    }

    public function executeIn(array $primaryKeys): QueryResult
    {
        $batchSize = count($primaryKeys);
        $this->inStatements[$batchSize] ??= $this->connection->prepareSelect(
            $this->inGenerator->apply(
                $this->select,
                $this->primaryKey,
                $batchSize
            )
        );

        return $this->inStatements[$batchSize]->executeQuery($primaryKeys);
    }
}
