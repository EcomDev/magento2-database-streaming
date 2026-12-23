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

class FakeTableMaintainerTest extends TestCase
{
    #[Test]
    public function createsSequentialTemporaryTableNamesAndRecordsOperation(): void
    {
        $maintainer = FakeTableMaintainer::new()->withTablePrefix('pref_');

        $first = $maintainer->createTableLike('price_index');
        $second = $maintainer->createTableLike('price_index');

        $this->assertSame('pref_price_index_tmp_1', $first);
        $this->assertSame('pref_price_index_tmp_2', $second);
        $this->assertEquals(
            [
                TableOperation::create('price_index', $first),
                TableOperation::create('price_index', $second),
            ],
            $maintainer->operations()
        );
    }

    #[Test]
    public function recordsSwitchOperations(): void
    {
        $maintainer = FakeTableMaintainer::new();

        $maintainer->switchTable('price_index', 'price_index_tmp_1');
        $maintainer->switchTable('stock_index', 'stock_index_tmp_1');

        $this->assertEquals(
            [
                TableOperation::switch('price_index', 'price_index_tmp_1'),
                TableOperation::switch('stock_index', 'stock_index_tmp_1'),
            ],
            $maintainer->operations()
        );
    }

    #[Test]
    public function recordsDropOperations(): void
    {
        $maintainer = FakeTableMaintainer::new();

        $maintainer->dropTable('price_index_tmp_1');
        $maintainer->dropTable('stock_index_tmp_1');

        $this->assertEquals(
            [
                TableOperation::drop('price_index_tmp_1'),
                TableOperation::drop('stock_index_tmp_1'),
            ],
            $maintainer->operations()
        );
    }
}
