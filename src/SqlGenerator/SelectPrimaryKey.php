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
use Magento\Framework\DB\Sql\Expression;

class SelectPrimaryKey
{
    public function __construct(private readonly IdentifierQuoter $quoter)
    {
    }

    public function build(Select $select, string $primaryKey): Select
    {
        $primaryKey = $this->quoter->quoteIdentifier($primaryKey);
        $select = clone $select;
        $select->reset(Select::COLUMNS);
        $select->reset(Select::LIMIT_OFFSET);
        $select->reset(Select::LIMIT_COUNT);
        $select->reset(Select::ORDER);
        $select->reset(Select::GROUP);
        $select->distinct(true);
        $select->columns(
            ['primary_key' => new Expression($primaryKey)]
        );
        $select->order('primary_key ASC');
        return $select;
    }
}
