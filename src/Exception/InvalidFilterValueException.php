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

class InvalidFilterValueException extends InvalidArgumentException implements DatabaseStreamingException
{
    /**
     * Asserts that an array filter value list is not empty
     *
     * @param list<T> $values
     *
     * @template T of int|string
     *
     * @phpstan-assert non-empty-list<T> $values
     */
    public static function assertNonEmpty(array $values): bool
    {
        if ($values === []) {
            throw self::emptyValues();
        }

        return true;
    }

    public static function emptyValues(): self
    {
        return new self('Filter value list cannot be empty');
    }
}
