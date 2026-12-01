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

use EcomDev\DatabaseStreaming\Exception\RowColumnMismatchException;
use EcomDev\DatabaseStreaming\QueryResult;

final class FakeQueryResult implements QueryResult
{
    private int $index = 0;

    public bool $closed = false;

    /**
     * Initializes fake query result with column header and positional rows
     *
     * @param list<string> $header
     * @param list<list<scalar|null>> $rows
     */
    private function __construct(
        private readonly array $header,
        private readonly array $rows
    ) {
    }

    public static function new(): self
    {
        return new self([], []);
    }

    /**
     * Returns a new fake query result configured with the given column names for fetchAssoc()
     *
     * @param list<string> $header
     */
    public function withHeader(array $header): self
    {
        return new self($header, $this->rows);
    }

    /**
     * Returns a new fake query result populated with the given positional rows
     *
     * @param list<list<scalar|null>> $rows
     */
    public function withRows(array $rows): self
    {
        return new self($this->header, [...$this->rows, ...$rows]);
    }

    /**
     * Fetches next row as a positional list
     *
     * @return list<scalar|null>|false
     */
    public function fetchRow(): array|false
    {
        if ($this->closed || !isset($this->rows[$this->index])) {
            $this->close();

            return false;
        }

        return $this->rows[$this->index++];
    }

    /**
     * Fetches next row as an associative array using the configured header
     *
     * @return array<string, scalar|null>|false
     */
    public function fetchAssoc(): array|false
    {
        $row = $this->fetchRow();
        if ($row === false) {
            return false;
        }

        if (count($this->header) !== count($row)) {
            throw RowColumnMismatchException::mismatch(count($this->header), count($row));
        }

        return array_combine($this->header, $row);
    }

    public function fetch(int $column = 0): mixed
    {
        $row = $this->fetchRow();
        if ($row === false) {
            return false;
        }

        return $row[$column] ?? null;
    }

    public function close(): void
    {
        $this->closed = true;
    }
}
