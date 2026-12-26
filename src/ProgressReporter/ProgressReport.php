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

final readonly class ProgressReport
{
    private function __construct(
        public string $title = '',
        public ?int $total = null,
        public int $current = 0,
        public int $invocations = 0,
        public bool $finished = false
    ) {
    }

    public static function new(string $title = ''): self
    {
        return new self($title);
    }

    public function withTotal(int $total): self
    {
        return new self($this->title, $total, $this->current, $this->invocations, $this->finished);
    }

    public function withProgress(int $current, int $invocations = 1): self
    {
        return new self($this->title, $this->total, $current, $this->invocations + $invocations, $this->finished);
    }

    public function finished(): self
    {
        return new self($this->title, $this->total, $this->current, $this->invocations, true);
    }
}
