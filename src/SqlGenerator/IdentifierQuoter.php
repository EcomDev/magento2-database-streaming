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

namespace EcomDev\DatabaseStreaming\SqlGenerator;

use EcomDev\DatabaseStreaming\Exception\EmptyIdentifierException;

class IdentifierQuoter
{
    /**
     * Quotes a simple or dot-qualified MySQL identifier segment by segment
     */
    public function quoteIdentifier(string $identifier): string
    {
        return implode(
            '.',
            array_map(
                $this->quoteSegment(...),
                explode('.', $identifier)
            )
        );
    }

    private function quoteSegment(string $segment): string
    {
        $trimmed = trim($segment);
        if ($trimmed === '') {
            throw EmptyIdentifierException::emptyIdentifier();
        }

        return sprintf('`%s`', str_replace('`', '``', $trimmed));
    }
}
