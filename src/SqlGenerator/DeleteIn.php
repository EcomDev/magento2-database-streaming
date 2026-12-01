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

use EcomDev\DatabaseStreaming\Exception\InvalidPlaceholderCountException;

class DeleteIn
{
    public function __construct(
        private readonly IdentifierQuoter $identifierQuoter
    ) {
    }

    /**
     * Generates DELETE FROM ... WHERE column IN (?, ...) statement
     */
    public function generate(string $tableName, string $column, int $count): string
    {
        if ($count < 1) {
            throw InvalidPlaceholderCountException::forIn($count);
        }

        return sprintf(
            'DELETE FROM %s WHERE %s IN (%s)',
            $this->identifierQuoter->quoteIdentifier($tableName),
            $this->identifierQuoter->quoteIdentifier($column),
            rtrim(str_repeat('?,', $count), ',')
        );
    }
}
