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

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class FakeProgressReporterTest extends TestCase
{
    #[Test]
    public function recordsInitialEmptyReportBeforeLifecycleCalls(): void
    {
        $reporter = FakeProgressReporter::new();

        $this->assertEquals(ProgressReport::new(), $reporter->report());
    }

    #[Test]
    public function collapsesProgressUpdatesIntoCurrentStepAndInvocationCount(): void
    {
        $reporter = FakeProgressReporter::new()->withTitle('Loading simple products');

        $reporter->start(3);
        $reporter->progress(1);
        $reporter->progress(2);
        $reporter->progress(3);
        $reporter->finish();

        $this->assertEquals(
            ProgressReport::new()
                ->withTitle('Loading simple products')
                ->withTotal(3)
                ->withProgress(3, 3)
                ->finished(),
            $reporter->report()
        );
    }

    #[Test]
    public function builderRecordsReportsAcrossImmutableTitleClonesInOrder(): void
    {
        $builder = FakeProgressReporterBuilder::new();
        $first = $builder->withTitle('Loading categories')->build();
        $second = $builder->withTitle('Loading products')->build();

        $first->start(2);
        $first->progress(1);
        $first->progress(2);
        $first->finish();

        $second->start(0);
        $second->finish();

        $this->assertEquals(
            [
                ProgressReport::new()
                    ->withTitle('Loading categories')
                    ->withTotal(2)
                    ->withProgress(2, 2)
                    ->finished(),
                ProgressReport::new()
                    ->withTitle('Loading products')
                    ->withTotal(0)
                    ->finished(),
            ],
            $builder->reports()
        );
    }
}
