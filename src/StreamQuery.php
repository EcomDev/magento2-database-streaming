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

namespace EcomDev\DatabaseStreaming;

interface StreamQuery
{
    public function executeRange(int $startId, int $endId): QueryResult;

    /**
     * @param non-empty-list<int> $primaryKeys
     */
    public function executeIn(array $primaryKeys): QueryResult;
}
