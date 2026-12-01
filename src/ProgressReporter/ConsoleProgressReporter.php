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
use Symfony\Component\Console\Helper\Helper;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Symfony Console ProgressBar implementation of ProgressReporter
 */
class ConsoleProgressReporter implements ProgressReporter
{
    private const string FORMAT = ' %current%/%max% [%bar%] %percent:3s%% %elapsed:6s%/%estimated:-6s%';

    private ?ProgressBar $progressBar = null;

    public function __construct(
        private readonly OutputInterface $output,
        private readonly string $title = '',
        private readonly float $redrawInterval = 0.1
    ) {
    }

    public function start(int $total): void
    {
        $progressBar = new ProgressBar($this->output, $total, $this->redrawInterval);
        $progressBar->setPlaceholderFormatter(
            'current',
            fn (ProgressBar $bar): string => str_pad($this->formatCount($bar->getProgress()), 7, ' ', STR_PAD_LEFT)
        );
        $progressBar->setPlaceholderFormatter(
            'max',
            fn (ProgressBar $bar): string => $this->formatCount($bar->getMaxSteps())
        );
        $progressBar->setPlaceholderFormatter(
            'estimated',
            static fn (ProgressBar $bar): string => Helper::formatTime($bar->getEstimated(), 2)
        );
        $format = $this->title !== '' ? ' %message%:' . self::FORMAT : self::FORMAT;

        $progressBar->setFormat($format);
        if ($this->title !== '') {
            $progressBar->setMessage($this->title);
        }

        if ($total > 0) {
            $progressBar->start($total);
        }

        $this->progressBar = $progressBar;
    }

    public function progress(int $current): void
    {
        $this->progressBar?->setProgress($current);
    }

    public function finish(): void
    {
        if ($this->progressBar === null) {
            return;
        }

        $this->progressBar->finish();
        $this->progressBar->display();
        $this->progressBar = null;
        $this->output->writeln('');
    }

    private function formatCount(int $value): string
    {
        if ($value >= 1_000 && $value < 500_000) {
            return sprintf('%01.2fK', $value / 1_000);
        }

        if ($value >= 500_000 && $value < 500_000_000) {
            return sprintf('%01.2fM', $value / 1_000_000);
        }

        if ($value >= 500_000_000) {
            return sprintf('%01.2fB', $value / 1_000_000_000);
        }

        return (string)$value;
    }
}
