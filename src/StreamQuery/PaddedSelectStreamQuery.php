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

namespace EcomDev\DatabaseStreaming\StreamQuery;

use EcomDev\DatabaseStreaming\QueryResult;
use EcomDev\DatabaseStreaming\StreamQuery;

use function count;

class PaddedSelectStreamQuery implements StreamQuery
{
    private const int DEFAULT_MAX_PADDING_BUCKET = 7;

    public function __construct(
        private SelectStreamQuery $streamQuery,
        private int $maxPaddingBucket = self::DEFAULT_MAX_PADDING_BUCKET
    ) {
    }

    public function executeRange(int $startId, int $endId): QueryResult
    {
        return $this->streamQuery->executeRange($startId, $endId);
    }

    public function executeIn(array $primaryKeys): QueryResult
    {
        $batchSize = count($primaryKeys);
        $maxBatchSize = 2 ** $this->maxPaddingBucket;
        $closestBatchSize = (int)($batchSize > 1 ? 2 ** ceil(log($batchSize, 2)) : 1);

        if ($closestBatchSize === $batchSize || $maxBatchSize < $closestBatchSize) {
            return $this->streamQuery->executeIn($primaryKeys);
        }

        return $this->streamQuery->executeIn(
            array_pad($primaryKeys, $closestBatchSize, $primaryKeys[$batchSize - 1])
        );
    }
}
