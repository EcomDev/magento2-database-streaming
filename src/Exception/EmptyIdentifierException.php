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

namespace EcomDev\DatabaseStreaming\Exception;

use InvalidArgumentException;

class EmptyIdentifierException extends InvalidArgumentException implements DatabaseStreamingException
{
    /**
     * Asserts that a table name is not empty
     *
     * @phpstan-assert non-empty-string $tableName
     */
    public static function assertTableName(string $tableName): void
    {
        if ($tableName === '') {
            throw self::emptyTableName();
        }
    }

    /**
     * Asserts that a column list is not empty
     *
     * @param list<string> $columns
     *
     * @phpstan-assert non-empty-list<string> $columns
     */
    public static function assertColumnList(array $columns): void
    {
        if ($columns === []) {
            throw self::emptyColumnList();
        }
    }

    /**
     * Asserts that a primary key column name is not empty
     *
     * @phpstan-assert non-empty-string $primaryKey
     */
    public static function assertPrimaryKey(string $primaryKey): void
    {
        if ($primaryKey === '') {
            throw self::emptyPrimaryKey();
        }
    }

    /**
     * Asserts that an identifier is not empty
     *
     * @phpstan-assert non-empty-string $identifier
     */
    public static function assertIdentifier(string $identifier): void
    {
        if ($identifier === '') {
            throw self::emptyIdentifier();
        }
    }

    public static function emptyTableName(): self
    {
        return new self('Table name cannot be empty');
    }

    public static function emptyColumnList(): self
    {
        return new self('Column list cannot be empty');
    }

    public static function emptyPrimaryKey(): self
    {
        return new self('Primary key column cannot be empty');
    }

    public static function emptyIdentifier(): self
    {
        return new self('Identifier cannot be empty');
    }
}
