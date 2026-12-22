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

class SelectCount
{
    public function __construct(private readonly IdentifierQuoter $quoter)
    {
    }

    public function build(Select $select, string $primaryKey): Select
    {
        $select = clone $select;
        $select->reset(Select::COLUMNS);
        $select->reset(Select::GROUP);
        $select->reset(Select::ORDER);
        $select->reset(Select::LIMIT_COUNT);
        $select->reset(Select::LIMIT_OFFSET);
        $select->columns(
            ['total' => sprintf('COUNT(DISTINCT %s)', $this->quoter->quoteIdentifier($primaryKey))]
        );

        return $select;
    }
}
