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

namespace EcomDev\DatabaseStreaming\BatchUpdater\Reader;

use Closure;
use EcomDev\DatabaseStreaming\Exception\ActiveReaderException;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\DatabaseStreaming\Testing\ConnectionEvent;
use EcomDev\DatabaseStreaming\Testing\FakeCommandResult;
use EcomDev\DatabaseStreaming\Testing\FakeConnection;
use EcomDev\DatabaseStreaming\Testing\FakeQueryResult;
use EcomDev\Magento2TestEssentials\ObjectManager;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class BatchReaderTest extends TestCase
{
    private ObjectManager $objectManager;

    /**
     * Recorded read lifecycle hook invocations
     *
     * @var list<string>
     */
    private array $lifecycle = [];

    private ?Closure $afterSuccess = null;

    protected function setUp(): void
    {
        $this->objectManager = ObjectManager::new()->withConfiguration(StreamingConfiguration::new());
        $this->lifecycle = [];
    }

    protected function tearDown(): void
    {
        $callback = $this->afterSuccess;
        $this->afterSuccess = null;
        if ($callback !== null && $this->status()->isSuccess()) {
            $callback();
        }
    }

    #[Test]
    public function delegatesTableName(): void
    {
        $readerConnection = $this->createReaderConnection(
            FakeConnection::new($this->objectManager)->withTablePrefix('pref_')
        );

        $tableName = $readerConnection->tableName('products');

        $this->assertSame('pref_products', $tableName);
    }

    #[Test]
    public function delegatesSelectSelectInAndSelectRangeBuilders(): void
    {
        $readerConnection = $this->createReaderConnection(FakeConnection::new($this->objectManager));

        $selectSql = (string)$readerConnection->select()->from('products')->assemble();
        $selectInSql = (string)$readerConnection->selectIn('entity_id', 2)->from('products')->assemble();
        $selectRangeSql = (string)$readerConnection->selectRange('entity_id')->from('products')->assemble();

        $this->assertStringContainsString('SELECT', $selectSql);
        $this->assertStringContainsString('`entity_id` IN(?,?)', $selectInSql);
        $this->assertStringContainsString('`entity_id` BETWEEN ? AND ?', $selectRangeSql);
    }

    #[Test]
    public function delegatesBeginTransactionAndCommit(): void
    {
        $innerConnection = FakeConnection::new($this->objectManager);
        $readerConnection = $this->createReaderConnection($innerConnection);

        $readerConnection->beginTransaction();
        $inTransactionBeforeCommit = $readerConnection->isInTransaction();
        $readerConnection->commit();

        $this->assertTrue($inTransactionBeforeCommit);
        $this->assertFalse($readerConnection->isInTransaction());
        $this->assertEquals([ConnectionEvent::begin(), ConnectionEvent::commit()], $innerConnection->events());
    }

    #[Test]
    public function delegatesBeginTransactionAndRollback(): void
    {
        $innerConnection = FakeConnection::new($this->objectManager);
        $readerConnection = $this->createReaderConnection($innerConnection);

        $readerConnection->beginTransaction();
        $readerConnection->rollback();

        $this->assertFalse($readerConnection->isInTransaction());
        $this->assertEquals([ConnectionEvent::begin(), ConnectionEvent::rollback()], $innerConnection->events());
    }

    #[Test]
    public function executesCommandsWithoutInvokingReadLifecycleHooks(): void
    {
        $innerConnection = FakeConnection::new($this->objectManager)
            ->onCommand(static fn (): FakeCommandResult => FakeCommandResult::new()->withAffectedRows(2));
        $readerConnection = $this->createReaderConnection($innerConnection);
        $statement = $readerConnection->prepare('DELETE FROM products WHERE entity_id IN (?, ?)');

        $result = $statement->executeCommand([1, 2]);
        $paddedResult = $statement->withPadding(2)->executeCommand([1]);

        $this->assertSame(2, $result->affectedRows());
        $this->assertSame(2, $paddedResult->affectedRows());
        $this->assertSame([], $this->lifecycle);
    }

    #[Test]
    public function fetchesRowsAndInvokesLifecycleHooksOnExhaustion(): void
    {
        $readerConnection = $this->readerReturning(['entity_id', 'sku'], [[1, 'alpha'], [2, 'beta']]);
        $statement = $readerConnection->prepareSelect(
            $readerConnection->selectIn('entity_id', 3)->from('products', ['entity_id', 'sku'])
        )->withPadding(3);

        $result = $statement->executeQuery([1, 2]);
        $rows = [];
        while (($row = $result->fetchRow()) !== false) {
            $rows[] = $row;
        }

        $this->assertSame([[1, 'alpha'], [2, 'beta']], $rows);
        $this->assertSame(['before', 'after'], $this->lifecycle);
    }

    #[Test]
    public function returnsFalseOnAllFetchMethodsAfterResultIsExhausted(): void
    {
        $readerConnection = $this->readerReturning(['entity_id', 'sku'], [[1, 'alpha']]);
        $result = $readerConnection->prepare('SELECT entity_id, sku FROM products')->executeQuery();
        $result->fetchRow();
        $result->fetchRow();

        $afterRow = $result->fetchRow();
        $afterAssoc = $result->fetchAssoc();
        $afterColumn = $result->fetch(0);

        $this->assertFalse($afterRow);
        $this->assertFalse($afterAssoc);
        $this->assertFalse($afterColumn);
    }

    #[Test]
    public function fetchesColumnValuesAndInvokesLifecycleHooksOnExhaustion(): void
    {
        $readerConnection = $this->readerReturning(['entity_id', 'sku'], [[1, 'alpha'], [2, 'beta']]);
        $statement = $readerConnection->prepare('SELECT entity_id, sku FROM products');

        $result = $statement->executeQuery();
        $skus = [];
        while (($sku = $result->fetch(1)) !== false) {
            $skus[] = $sku;
        }

        $this->assertSame(['alpha', 'beta'], $skus);
        $this->assertSame(['before', 'after'], $this->lifecycle);
    }

    #[Test]
    public function invokesAfterReadWhenQueryExecutionThrows(): void
    {
        $innerConnection = FakeConnection::new($this->objectManager)->onQuery(
            static function (): FakeQueryResult {
                throw new RuntimeException('query error');
            }
        );
        $readerConnection = $this->createReaderConnection($innerConnection);
        $statement = $readerConnection->prepare('SELECT 1');

        $this->afterSuccess = function (): void {
            $this->assertSame(['before', 'after'], $this->lifecycle);
        };
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('query error');

        $statement->executeQuery();
    }

    #[Test]
    public function rejectsChangingPaddingWhileReaderQueryResultIsActive(): void
    {
        $readerConnection = $this->readerReturning(['entity_id'], [[1]]);
        $statement = $readerConnection->prepare('SELECT entity_id FROM products WHERE entity_id IN (?, ?)');
        $result = $statement->executeQuery([1, 2]);

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $statement->withPadding(2);
    }

    #[Test]
    public function rejectsExecutingQueryWhileReaderQueryResultIsActive(): void
    {
        $readerConnection = $this->readerReturning(['entity_id'], [[1]]);
        $statement = $readerConnection->prepare('SELECT entity_id FROM products');
        $result = $statement->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $statement->executeQuery();
    }

    #[Test]
    public function rejectsExecutingCommandWhileReaderQueryResultIsActive(): void
    {
        $readerConnection = $this->readerReturning(['entity_id'], [[1]]);
        $statement = $readerConnection->prepare('SELECT entity_id FROM products');
        $result = $statement->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $statement->executeCommand();
    }

    /**
     * Creates a BatchReaderConnection backed by a FakeConnection returning the given rows
     *
     * @param list<string> $header
     * @param list<list<scalar|null>> $rows
     */
    private function readerReturning(array $header, array $rows): BatchReaderConnection
    {
        return $this->createReaderConnection(
            FakeConnection::new($this->objectManager)->onQuery(
                static fn (): FakeQueryResult => FakeQueryResult::new()->withHeader($header)->withRows($rows)
            )
        );
    }

    /**
     * Creates a BatchReaderConnection recording before/after read lifecycle hooks
     */
    private function createReaderConnection(FakeConnection $innerConnection): BatchReaderConnection
    {
        return $this->objectManager->create(BatchReaderFactory::class)->createConnection(
            $innerConnection,
            function (): void {
                $this->lifecycle[] = 'before';
            },
            function (): void {
                $this->lifecycle[] = 'after';
            }
        );
    }
}
