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

namespace EcomDev\DatabaseStreaming\Exception;

use InvalidArgumentException;

class StatementPaddingException extends InvalidArgumentException implements DatabaseStreamingException
{
    /**
     * Asserts that a padding parameter count is at least 1
     *
     * @phpstan-assert positive-int $parameterCount
     */
    public static function assertPositiveCount(int $parameterCount): void
    {
        if ($parameterCount < 1) {
            throw self::nonPositiveCount($parameterCount);
        }
    }

    public static function assertPadBounds(int $parameterCount, int $padToCount): void
    {
        if ($parameterCount === 0) {
            throw self::emptyParameters();
        }

        if ($parameterCount > $padToCount) {
            throw self::tooManyParameters($padToCount, $parameterCount);
        }
    }

    public static function nonPositiveCount(int $parameterCount): self
    {
        return new self(
            sprintf('Padding parameter count must be at least 1, got %d', $parameterCount)
        );
    }

    public static function emptyParameters(): self
    {
        return new self('Cannot pad empty parameter list');
    }

    public static function tooManyParameters(int $expectedMax, int $actual): self
    {
        return new self(
            sprintf(
                'Statement expects at most %d parameters for padding, got %d',
                $expectedMax,
                $actual
            )
        );
    }
}
