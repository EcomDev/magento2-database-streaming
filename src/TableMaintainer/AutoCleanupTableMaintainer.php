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

class AutoCleanupTableMaintainer implements TableMaintainer
{
    /**
     * Created temporary tables tracked for automatic cleanup
     *
     * @var array<string, true>
     */
    private array $createdTables = [];

    public function __construct(
        private readonly TableMaintainer $inner
    ) {
    }

    public function createTableLike(string $originalTable): string
    {
        $newTable = $this->inner->createTableLike($originalTable);
        $this->createdTables[$newTable] = true;

        return $newTable;
    }

    public function switchTable(string $originalTable, string $newTable): void
    {
        $this->inner->switchTable($originalTable, $newTable);
        unset($this->createdTables[$newTable]);
    }

    public function dropTable(string $tableName): void
    {
        unset($this->createdTables[$tableName]);
        $this->inner->dropTable($tableName);
    }

    private function cleanup(): void
    {
        foreach (array_keys($this->createdTables) as $table) {
            $this->inner->dropTable($table);
        }

        $this->createdTables = [];
    }

    public function __destruct()
    {
        $this->cleanup();
    }
}
