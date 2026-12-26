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

use EcomDev\DatabaseStreaming\ProgressReporter;

class InMemoryProgressReporter implements ProgressReporter
{
    public function __construct(
        private ProgressReport $report
    ) {
    }

    public function start(int $total): void
    {
        $this->report = $this->report->withTotal($total);
    }

    public function progress(int $current): void
    {
        $this->report = $this->report->withProgress($current);
    }

    public function finish(): void
    {
        $this->report = $this->report->finished();
    }

    public function report(): ProgressReport
    {
        return $this->report;
    }
}
