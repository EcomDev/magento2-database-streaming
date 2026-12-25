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

use Magento\Framework\DB\Select;

class SelectBetween
{
    public function __construct(
        private readonly IdentifierQuoter $identifierQuoter
    ) {
    }

    public function apply(Select $select, string $column): Select
    {
        $quotedColumn = $this->identifierQuoter->quoteIdentifier($column);
        $select = clone $select;

        return $select->where(
            sprintf('%s BETWEEN ? AND ?', $quotedColumn),
            type: Select::TYPE_CONDITION
        );
    }
}
