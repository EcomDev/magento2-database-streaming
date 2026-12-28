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

namespace EcomDev\DatabaseStreaming\StreamQuery;

use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\Exception\EmptyIdentifierException;
use EcomDev\DatabaseStreaming\StreamQuery;
use EcomDev\DatabaseStreaming\StreamQueryFactory;
use Magento\Framework\DB\Select;
use Magento\Framework\ObjectManagerInterface;

class SelectStreamQueryFactory implements StreamQueryFactory
{
    public function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    public function create(Connection $connection, Select $select, string $primaryKey): StreamQuery
    {
        EmptyIdentifierException::assertIdentifier($primaryKey);

        return $this->objectManager->create(
            SelectStreamQuery::class,
            [
                'connection' => $connection,
                'select' => clone $select,
                'primaryKey' => $primaryKey
            ]
        );
    }
}
