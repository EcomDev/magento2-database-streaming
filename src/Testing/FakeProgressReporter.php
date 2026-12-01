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

use EcomDev\DatabaseStreaming\ProgressReporter;

/**
 * In-memory fake ProgressReporter summarizing start total, collapsed progress updates, and completion
 */
final class FakeProgressReporter implements ProgressReporter
{
    private ?int $total = null;

    private int $current = 0;

    private int $invocations = 0;

    private bool $finished = false;

    private function __construct(
        private string $title = ''
    ) {
    }

    public static function new(): self
    {
        return new self();
    }

    public function withTitle(string $title): self
    {
        $reporter = clone $this;
        $reporter->title = $title;

        return $reporter;
    }

    public function start(int $total): void
    {
        $this->total = $total;
    }

    public function progress(int $current): void
    {
        $this->current = $current;
        $this->invocations++;
    }

    public function finish(): void
    {
        $this->finished = true;
    }

    public function report(): ProgressReport
    {
        $report = ProgressReport::new();
        if ($this->title !== '') {
            $report = $report->withTitle($this->title);
        }

        if ($this->total !== null) {
            $report = $report->withTotal($this->total);
        }

        if ($this->invocations > 0) {
            $report = $report->withProgress($this->current, $this->invocations);
        }

        if ($this->finished) {
            $report = $report->finished();
        }

        return $report;
    }
}
