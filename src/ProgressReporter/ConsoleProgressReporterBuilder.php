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

use EcomDev\DatabaseStreaming\Exception\UnconfiguredBuilderException;
use EcomDev\DatabaseStreaming\ProgressReporter;
use EcomDev\DatabaseStreaming\ProgressReporterBuilder;
use Magento\Framework\ObjectManagerInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Immutable fluent builder for constructing Symfony Console ProgressReporter instances
 */
class ConsoleProgressReporterBuilder implements ProgressReporterBuilder
{
    private const float DEFAULT_REDRAW_INTERVAL = 0.1;

    private string $title = '';

    private ?OutputInterface $output = null;

    private float $redrawInterval = self::DEFAULT_REDRAW_INTERVAL;

    public function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    public function withTitle(string $title): static
    {
        $builder = clone $this;
        $builder->title = $title;

        return $builder;
    }

    public function withOutput(OutputInterface $output): static
    {
        $builder = clone $this;
        $builder->output = $output;

        return $builder;
    }

    public function withRedrawInterval(float $redrawInterval): static
    {
        $builder = clone $this;
        $builder->redrawInterval = $redrawInterval;

        return $builder;
    }

    public function build(): ProgressReporter
    {
        if ($this->output === null) {
            throw UnconfiguredBuilderException::missingConsoleOutput();
        }

        return $this->objectManager->create(
            ConsoleProgressReporter::class,
            [
                'output' => $this->output,
                'title' => $this->title,
                'redrawInterval' => $this->redrawInterval,
            ]
        );
    }
}
