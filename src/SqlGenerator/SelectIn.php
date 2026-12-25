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
use Magento\Framework\DB\Select;

class SelectIn
{
    public function __construct(
        private readonly IdentifierQuoter $identifierQuoter
    ) {
    }

    public function apply(Select $select, string $column, int $count): Select
    {
        InvalidPlaceholderCountException::assertPositive($count);

        $quotedColumn = $this->identifierQuoter->quoteIdentifier($column);
        $select = clone $select;

        return $select->where(
            sprintf('%s IN (%s)', $quotedColumn, rtrim(str_repeat('?,', $count), ',')),
            type: Select::TYPE_CONDITION
        );
    }
}
