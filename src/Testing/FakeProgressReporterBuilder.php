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

namespace EcomDev\DatabaseStreaming\Testing;

use ArrayObject;
use EcomDev\DatabaseStreaming\ProgressReporter;
use EcomDev\DatabaseStreaming\ProgressReporterBuilder;

/**
 * In-memory fake ProgressReporterBuilder recording ProgressReport snapshots across clones
 */
final class FakeProgressReporterBuilder implements ProgressReporterBuilder
{
    private string $title = '';

    /**
     * Shared list of all FakeProgressReporter instances built from this builder or its clones
     *
     * @var ArrayObject<int, FakeProgressReporter>
     */
    private readonly ArrayObject $reporters;

    private function __construct()
    {
        $this->reporters = new ArrayObject();
    }

    public static function new(): self
    {
        return new self();
    }

    public function withTitle(string $title): static
    {
        $builder = clone $this;
        $builder->title = $title;

        return $builder;
    }

    public function build(): ProgressReporter
    {
        $reporter = FakeProgressReporter::new()->withTitle($this->title);
        $this->reporters->append($reporter);

        return $reporter;
    }

    /**
     * Returns ProgressReport snapshots for all reporters built from this builder and its clones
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
