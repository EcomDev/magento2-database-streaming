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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class IdentifierQuoterTest extends TestCase
{
    private IdentifierQuoter $quoter;

    protected function setUp(): void
    {
        $this->quoter = new IdentifierQuoter();
    }

    #[Test]
    #[DataProvider('validIdentifiers')]
    public function quotesValidIdentifiers(string $input, string $expected): void
    {
        $quoted = $this->quoter->quoteIdentifier($input);

        $this->assertSame($expected, $quoted);
    }

    /**
     * Provides valid SQL identifiers and their expected MySQL backtick-quoted forms
     *
     * @return iterable<string, array{string, string}>
     */
    public static function validIdentifiers(): iterable
    {
        yield 'simple column' => ['entity_id', '`entity_id`'];
        yield 'table and column' => ['table.name', '`table`.`name`'];
        yield 'schema table and column' => ['catalog.product.sku', '`catalog`.`product`.`sku`'];
        yield 'whitespace around segments' => ['  table . name  ', '`table`.`name`'];
        yield 'embedded backtick in column' => ['col`name', '`col``name`'];
        yield 'embedded backticks in qualified identifier' => ['a`b.c`d', '`a``b`.`c``d`'];
        yield 'backticks are escaped rather than treated as quoted' => ['`table`.`name`', '```table```.```name```'];
    }

    #[Test]
    #[DataProvider('emptyIdentifiers')]
    public function rejectsEmptyIdentifierOrSegment(string $input): void
    {
        $this->expectExceptionObject(EmptyIdentifierException::emptyIdentifier());

        $this->quoter->quoteIdentifier($input);
    }

    /**
     * Provides invalid empty identifiers and identifiers with empty segments
     *
     * @return iterable<string, array{string}>
     */
    public static function emptyIdentifiers(): iterable
    {
        yield 'empty string' => [''];
        yield 'whitespace only' => ['   '];
        yield 'leading dot' => ['.column'];
        yield 'trailing dot' => ['table.'];
        yield 'consecutive dots' => ['table..column'];
        yield 'whitespace segment' => ['table.   '];
    }
}
