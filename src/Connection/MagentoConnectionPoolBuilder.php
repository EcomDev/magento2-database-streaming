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

namespace EcomDev\DatabaseStreaming\Connection;

use EcomDev\DatabaseStreaming\ConnectionPoolBuilder;
use EcomDev\DatabaseStreaming\Exception\InvalidPoolCapacityException;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\ObjectManagerInterface;

/**
 * Immutable fluent builder for creating locally-scoped MagentoConnectionPool instances via ObjectManager
 */
class MagentoConnectionPoolBuilder implements ConnectionPoolBuilder
{
    private const int DEFAULT_MAX_IDLE_CONNECTIONS = 10;

    private string $connectionName = ResourceConnection::DEFAULT_CONNECTION;

    private int $maxIdleConnections = self::DEFAULT_MAX_IDLE_CONNECTIONS;

    public function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    public function withConnectionName(string $connectionName): self
    {
        $builder = clone $this;
        $builder->connectionName = $connectionName;

        return $builder;
    }

    public function withMaxIdleConnections(int $maxIdleConnections): self
    {
        InvalidPoolCapacityException::assertNonNegative($maxIdleConnections);

        $builder = clone $this;
        $builder->maxIdleConnections = $maxIdleConnections;

        return $builder;
    }

    public function build(): MagentoConnectionPool
    {
        return $this->objectManager->create(
            MagentoConnectionPool::class,
            [
                'connectionName' => $this->connectionName,
                'maxIdleConnections' => $this->maxIdleConnections,
            ]
        );
    }
}
