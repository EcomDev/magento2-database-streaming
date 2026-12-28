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
use EcomDev\Magento2TestEssentials\ObjectManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

class ConsoleProgressReporterTest extends TestCase
{
    private BufferedOutput $output;

    private ConsoleProgressReporterBuilder $builder;

    private ConsoleProgressReporterBuilder $configuredBuilder;

    protected function setUp(): void
    {
        $this->output = new BufferedOutput();
        $this->builder = ObjectManager::new()->create(ConsoleProgressReporterBuilder::class);
        $this->configuredBuilder = $this->builder
            ->withOutput($this->output)
            ->withRedrawInterval(0.0);
    }

    #[Test]
    public function rejectsBuildingWithoutOutputConfigured(): void
    {
        $builder = $this->builder->withTitle('Loading products');

        $this->expectExceptionObject(UnconfiguredBuilderException::missingConsoleOutput());

        $builder->build();
    }

    #[Test]
    public function rendersTitledProgressBarAndTrailingNewlineToOutput(): void
    {
        $reporter = $this->configuredBuilder->withTitle('Loading simple products')->build();

        $reporter->start(3);
        $reporter->progress(1);
        $reporter->progress(2);
        $reporter->progress(3);
        $reporter->finish();

        $rendered = $this->output->fetch();
        $this->assertStringContainsString('Loading simple products:', $rendered);
        $this->assertStringContainsString('      3/3', $rendered);
        $this->assertStringContainsString('100%', $rendered);
        $this->assertStringEndsWith(PHP_EOL, $rendered);
    }

    #[Test]
    public function rendersUntitledProgressBarWithoutMessagePrefix(): void
    {
        $reporter = $this->configuredBuilder->build();

        $reporter->start(2);
        $reporter->progress(2);
        $reporter->finish();

        $rendered = $this->output->fetch();
        $this->assertStringContainsString('      2/2', $rendered);
        $this->assertStringContainsString('100%', $rendered);
        $this->assertStringNotContainsString(':', $rendered);
    }

    #[Test]
    public function rendersBoundedProgressBarEvenWhenTotalIsZero(): void
    {
        $reporter = $this->configuredBuilder->withTitle('Loading empty set')->build();

        $reporter->start(0);
        $reporter->finish();

        $rendered = $this->output->fetch();
        $this->assertStringContainsString('Loading empty set:', $rendered);
        $this->assertStringContainsString('      0/0', $rendered);
        $this->assertStringContainsString('100%', $rendered);
        $this->assertStringEndsWith(PHP_EOL, $rendered);
    }

    #[Test]
    #[DataProvider('largeRowCounts')]
    public function formatsLargeCountsWithHumanReadableSuffixes(
        int $total,
        int $step,
        string $expectedRatio
    ): void {
        $reporter = $this->configuredBuilder->build();

        $reporter->start($total);
        $reporter->progress($step);
        $reporter->finish();

        $this->assertStringContainsString($expectedRatio, $this->output->fetch());
    }

    /**
     * Provides large progress counts and their expected human-readable K/M/B ratios
     *
     * @return iterable<string, array{int, int, string}>
     */
    public static function largeRowCounts(): iterable
    {
        yield 'thousands (K)' => [2_500, 1_500, '  1.50K/2.50K'];
        yield 'millions (M)' => [1_500_000, 750_000, '  0.75M/1.50M'];
        yield 'billions (B)' => [2_500_000_000, 1_250_000_000, '  1.25B/2.50B'];
    }

    #[Test]
    public function ignoresProgressAndFinishCallsBeforeStart(): void
    {
        $reporter = $this->configuredBuilder->build();

        $reporter->progress(1);
        $reporter->finish();

        $this->assertSame('', $this->output->fetch());
    }

    #[Test]
    public function ignoresProgressAndFinishCallsAfterFinish(): void
    {
        $reporter = $this->configuredBuilder->build();
        $reporter->start(2);
        $reporter->finish();
        $this->output->fetch();

        $reporter->progress(1);
        $reporter->finish();

        $this->assertSame('', $this->output->fetch());
    }
}
