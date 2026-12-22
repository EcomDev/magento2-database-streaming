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

use EcomDev\DatabaseStreaming\Exception\EmptyIdentifierException;
use EcomDev\DatabaseStreaming\Exception\InvalidBatchSizeException;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Sql\Expression;

class SelectRange
{
    private const int DEFAULT_BATCH_SIZE = 5000;

    private int $batchSize = self::DEFAULT_BATCH_SIZE;
    private bool $includeRangeCount = false;

    public function __construct(private readonly IdentifierQuoter $quoter)
    {
    }

    public function build(Select $select, string $primaryKey): Select
    {
        EmptyIdentifierException::assertIdentifier($primaryKey);
        $primaryKey = $this->quoter->quoteIdentifier($primaryKey);
        $select = clone $select;
        $select->reset(Select::COLUMNS);
        $select->reset(Select::GROUP);
        $select->reset(Select::ORDER);
        $select->reset(Select::LIMIT_COUNT);
        $select->reset(Select::LIMIT_OFFSET);
        $select->order('min_id ASC');
        $select->group(new Expression(sprintf('%s DIV %d', $primaryKey, $this->batchSize)));

        $columns = [
            'min_id' => sprintf('MIN(%s)', $primaryKey),
            'max_id' => sprintf('MAX(%s)', $primaryKey),
        ];

        if ($this->includeRangeCount) {
            $columns['total'] = sprintf('COUNT(DISTINCT %s)', $primaryKey);
        }

        $select->columns($columns);

        return $select;
    }

    public function withBatchSize(int $value): self
    {
        $other = clone $this;
        InvalidBatchSizeException::assertPositive($value);
        $other->batchSize = $value;
        return $other;
    }

    public function withRangeCount(): self
    {
        $other = clone $this;
        $other->includeRangeCount = true;
        return $other;
    }
}
