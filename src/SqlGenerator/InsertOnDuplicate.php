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
use EcomDev\DatabaseStreaming\Exception\InvalidBatchSizeException;

class InsertOnDuplicate
{
    public function __construct(
        private readonly IdentifierQuoter $identifierQuoter
    ) {
    }

    /**
     * Generates INSERT ... ON DUPLICATE KEY UPDATE statement
     * It can be used in prepared statement generation
     *
     * @param list<string> $columns
     * @param list<string> $onUpdate
     */
    public function generate(string $tableName, array $columns, int $rowCount, array $onUpdate = []): string
    {
        if ($columns === []) {
            throw EmptyIdentifierException::emptyColumnList();
        }

        if ($rowCount < 1) {
            throw InvalidBatchSizeException::mustBePositive($rowCount);
        }

        $sqlOnUpdate = '';

        if ($onUpdate) {
            $sqlOnUpdate = sprintf(
                ' AS `new` ON DUPLICATE KEY UPDATE %s',
                implode(
                    ',',
                    array_map(
                        fn (string $column): string => sprintf(
                            '%1$s = `new`.%1$s',
                            $this->identifierQuoter->quoteIdentifier($column)
                        ),
                        $onUpdate
                    )
                )
            );
        }

        $rowLine = rtrim(str_repeat('?,', count($columns)), ',');
        $rowLines = str_repeat(
            "($rowLine),",
            $rowCount
        );

        return sprintf(
            'INSERT INTO %s (%s) VALUES %s%s',
            $this->identifierQuoter->quoteIdentifier($tableName),
            implode(',', array_map($this->identifierQuoter->quoteIdentifier(...), $columns)),
            rtrim(
                $rowLines,
                ','
            ),
            $sqlOnUpdate
        );
    }
}
