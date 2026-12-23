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

use EcomDev\DatabaseStreaming\TableMaintainer;

class LikeTableMaintainer implements TableMaintainer
{
    public function __construct(
        private readonly TableOperations $tableOperations,
        private readonly string $connectionName
    ) {
    }

    public function createTableLike(string $originalTable): string
    {
        $resolvedOriginal = $this->tableOperations->resolveTable($originalTable, $this->connectionName);
        $newTable = $this->tableOperations->temporaryTableName($resolvedOriginal, 'tmp', $this->connectionName);
        $this->tableOperations->copyTableStructure($resolvedOriginal, $newTable, $this->connectionName);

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
