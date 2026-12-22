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

use EcomDev\DatabaseStreaming\Exception\InvalidFilterValueException;
use Magento\Framework\DB\Select;

/**
 * Filter select builder
 */
class SelectFilter
{
    public function __construct(
        private readonly IdentifierQuoter $identifierQuoter
    ) {
    }

    /**
     * Applies filter based on value type
     *
     * @param list<int|string>|int|string|null $value
     */
    public function apply(
        Select $select,
        string $column,
        array|int|string|null $value
    ): Select {

        $column = $this->identifierQuoter->quoteIdentifier($column);
        $select = clone $select;
        return match (gettype($value)) {
            'NULL' => $select->where(
                sprintf('%s IS NULL', $column)
            ),
            'array' => $select->where(
                sprintf('%s IN (?)', $column),
                $value,
                InvalidFilterValueException::assertNonEmpty($value)
                    && array_all($value, static fn(string|int $value) => is_int($value)) ? 'INT' : null
            ),
            'integer' => $select->where(
                sprintf('%s = ?', $column),
                $value,
                'INT'
            ),
            default => $select->where(sprintf('%s = ?', $column), $value)
        };
    }
}
