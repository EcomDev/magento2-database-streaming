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

namespace EcomDev\DatabaseStreaming\ProgressReporter;

use ArrayObject;
use EcomDev\DatabaseStreaming\ProgressReporter;
use EcomDev\DatabaseStreaming\ProgressReporterBuilder;
use Magento\Framework\ObjectManagerInterface;

class InMemoryProgressReporterBuilder implements ProgressReporterBuilder
{
    private string $title = '';

    /**
     * Collection of created in memory reporters
     *
     * @var ArrayObject<int,InMemoryProgressReporter>
     */
    private ArrayObject $reporters;

    public function __construct(
        private readonly ObjectManagerInterface $objectManager,
    ) {
        $this->reporters = new ArrayObject();
    }

    public function withTitle(string $title): static
    {
        $builder = clone $this;
        $builder->title = $title;
        return $builder;
    }

    public function build(): ProgressReporter
    {
        $reporter = $this->objectManager->create(
            InMemoryProgressReporter::class,
            [
                'report' => ProgressReport::new($this->title)
            ]
        );
        $this->reporters->append($reporter);
        return $reporter;
    }

    /**
     * Returns ProgressReport snapshots for all reporters built from this
     *
     * @return list<ProgressReport>
     */
    public function reports(): array
    {
        $reports = [];
        foreach ($this->reporters as $reporter) {
            $reports[] = $reporter->report();
        }
        return $reports;
    }
}
