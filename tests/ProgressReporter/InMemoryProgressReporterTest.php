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

use EcomDev\Magento2TestEssentials\ObjectManager;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class InMemoryProgressReporterTest extends TestCase
{
    private InMemoryProgressReporterBuilder $builder;

    protected function setUp(): void
    {
        $this->builder = ObjectManager::new()->create(InMemoryProgressReporterBuilder::class);
    }

    #[Test]
    public function recordsInitialEmptyReportBeforeLifecycleCalls(): void
    {
        $reporter = $this->builder->build();
        $this->assertEquals([ProgressReport::new()], $this->builder->reports());
    }

    #[Test]
    public function collapsesProgressUpdatesIntoCurrentStepAndInvocationCount(): void
    {
        $reporter = $this->builder->withTitle('Loading simple products')->build();

        $reporter->start(3);
        $reporter->progress(1);
        $reporter->progress(2);
        $reporter->progress(3);
        $reporter->finish();

        $this->assertEquals(
            [
                ProgressReport::new('Loading simple products')
                    ->withTotal(3)
                    ->withProgress(3, 3)
                    ->finished()
            ],
            $this->builder->reports()
        );
    }

    #[Test]
    public function builderRecordsReportsAcrossImmutableTitleClonesInOrder(): void
    {
        $first = $this->builder->withTitle('Loading categories')->build();
        $second = $this->builder->withTitle('Loading products')->build();

        $first->start(2);
        $first->progress(1);
        $first->progress(2);
        $first->finish();

        $second->start(0);
        $second->finish();

        $this->assertEquals(
            [
                ProgressReport::new('Loading categories')
                    ->withTotal(2)
                    ->withProgress(2, 2)
                    ->finished(),
                ProgressReport::new('Loading products')
                    ->withTotal(0)
                    ->finished(),
            ],
            $this->builder->reports()
        );
    }
}
