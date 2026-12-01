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

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class NullProgressReporterTest extends TestCase
{
    #[Test]
    public function builderCreatesImmutableCopyAndBuildsNullProgressReporter(): void
    {
        $builder = new NullProgressReporterBuilder();

        $titled = $builder->withTitle('Loading products');
        $reporter = $titled->build();

        $this->assertNotSame($builder, $titled);
        $this->assertInstanceOf(NullProgressReporter::class, $reporter);
    }

    #[Test]
    public function acceptsStartProgressAndFinishCallsWithoutSideEffects(): void
    {
        $reporter = new NullProgressReporter();

        $reporter->start(10);
        $reporter->progress(5);
        $reporter->finish();

        $this->addToAssertionCount(1);
    }
}
