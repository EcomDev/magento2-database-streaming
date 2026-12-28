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

namespace EcomDev\DatabaseStreaming\Connection;

use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\Statement;
use Magento\Framework\DB\Select;

class RecordingConnection implements Connection
{
    /**
     * @var list<string>
     */
    private array $preparedQueries = [];

    public function __construct(private readonly Connection $connection)
    {
    }

    public function select(): Select
    {
        return $this->connection->select();
    }

    public function prepareSelect(Select $query): Statement
    {
        $this->preparedQueries[] = (string)$query->assemble();

        return $this->connection->prepareSelect($query);
    }

    public function prepare(string $sql): Statement
    {
        $this->preparedQueries[] = $sql;

        return $this->connection->prepare($sql);
    }

    public function beginTransaction(): void
    {
        $this->connection->beginTransaction();
    }

    public function commit(): void
    {
        $this->connection->commit();
    }

    public function rollback(): void
    {
        $this->connection->rollback();
    }

    public function isInTransaction(): bool
    {
        return $this->connection->isInTransaction();
    }

    public function tableName(string $tableName): string
    {
        return $this->connection->tableName($tableName);
    }

    /**
     * @return list<string>
     */
    public function preparedQueries(): array
    {
        return $this->preparedQueries;
    }
}
