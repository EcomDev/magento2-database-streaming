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

namespace EcomDev\DatabaseStreaming\TableMaintainer;

use EcomDev\DatabaseStreaming\TableMaintainer;
use EcomDev\DatabaseStreaming\TableMaintainerBuilder;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\ObjectManagerInterface;

class DeclarativeSchemaTableMaintainerBuilder implements TableMaintainerBuilder
{
    private string $connectionName = ResourceConnection::DEFAULT_CONNECTION;

    private bool $autoCleanup = true;

    public function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    public function withConnectionName(string $connectionName): static
    {
        $builder = clone $this;
        $builder->connectionName = $connectionName;

        return $builder;
    }

    public function withoutAutoCleanup(): static
    {
        $builder = clone $this;
        $builder->autoCleanup = false;

        return $builder;
    }

    public function build(): TableMaintainer
    {
        $maintainer = $this->objectManager->create(
            DeclarativeSchemaTableMaintainer::class,
            ['connectionName' => $this->connectionName]
        );

        if (!$this->autoCleanup) {
            return $maintainer;
        }

        return $this->objectManager->create(
            AutoCleanupTableMaintainer::class,
            ['inner' => $maintainer]
        );
    }
}
