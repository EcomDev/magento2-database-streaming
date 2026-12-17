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
 * Applies string, int, null, or non-empty list filter values onto a Magento Select using IdentifierQuoter
 */
class SelectFilter
{
    public function __construct(
        private readonly IdentifierQuoter $identifierQuoter
    ) {
    }

    /**
     * Adds a WHERE clause mapping null to IS NULL, scalar or single-item array to =, and multi-item array to IN
     *
     * @param list<int|string>|int|string|null $value
     */
    public function apply(
        Select $select,
        string $column,
        array|int|string|null $value
    ): Select {
        $quotedColumn = $this->identifierQuoter->quoteIdentifier($column);

        if ($value === null) {
            return $select->where(sprintf('%s IS NULL', $quotedColumn), type: Select::TYPE_CONDITION);
        }

        if (is_array($value)) {
            InvalidFilterValueException::assertNonEmpty($value);

            if (count($value) === 1) {
                return $select->where(sprintf('%s = ?', $quotedColumn), $value[0]);
            }

            return $select->where(sprintf('%s IN (?)', $quotedColumn), $value);
        }

        return $select->where(sprintf('%s = ?', $quotedColumn), $value);
    }
}
