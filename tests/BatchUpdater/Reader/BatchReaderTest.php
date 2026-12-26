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
use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\Connection\MagentoConnectionPool;
use EcomDev\DatabaseStreaming\Connection\MagentoConnectionPoolBuilder;
use EcomDev\DatabaseStreaming\Exception\ActiveReaderException;
use EcomDev\DatabaseStreaming\Exception\StatementPaddingException;
use EcomDev\DatabaseStreaming\Integration\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\DatabaseStreaming\SqlGenerator\SelectIn;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class BatchReaderTest extends TestCase
{
    private static ?DbContainer $container = null;

    private ObjectManager $objectManager;

    private DatabaseUtility $database;

    private MagentoConnectionPool $pool;

    /**
     * Recorded read lifecycle hook invocations
     *
     * @var list<string>
     */
    private array $lifecycle = [];

    private ?Closure $afterSuccess = null;

    public static function setUpBeforeClass(): void
    {
        self::$container = DatabaseContainerFactory::createWithSchema();
    }

    public static function tearDownAfterClass(): void
    {
        self::$container = null;
    }

    protected function setUp(): void
    {
        $this->objectManager = ObjectManager::new()->withConfiguration(
            DatabaseConfiguration::new(DatabaseContainerFactory::deploymentConfig(self::$container)),
            StreamingConfiguration::new()
        );
        $this->database = DatabaseUtility::create($this->objectManager);
        $this->objectManager->get(ResourceConnection::class)
            ->getConnection()
            ->truncateTable('ecomdev_data_streaming_entity');

        $this->pool = $this->objectManager->create(MagentoConnectionPoolBuilder::class)->build();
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
        $readerConnection = $this->createReaderConnection();

        $tableName = $readerConnection->tableName('ecomdev_data_streaming_entity');

        $this->assertSame('ecomdev_data_streaming_entity', $tableName);
    }

    #[Test]
    public function delegatesSelectBuilder(): void
    {
        $readerConnection = $this->createReaderConnection();

        $selectSql = (string)$readerConnection->select()->from('ecomdev_data_streaming_entity')->assemble();

        $this->assertStringContainsString('ecomdev_data_streaming_entity', $selectSql);
    }

    #[Test]
    public function delegatesBeginTransactionAndCommit(): void
    {
        $readerConnection = $this->createReaderConnection();
        $insert = $readerConnection->prepare(
            'INSERT INTO ecomdev_data_streaming_entity (entity_id, sku) VALUES (?, ?)'
        );

        $readerConnection->beginTransaction();
        $inTransactionBeforeCommit = $readerConnection->isInTransaction();
        $insert->executeCommand([1, 'committed']);
        $readerConnection->commit();

        $this->assertTrue($inTransactionBeforeCommit);
        $this->assertFalse($readerConnection->isInTransaction());
        $this->assertEquals([[1, 'committed']], $this->entityRows());
    }

    #[Test]
    public function delegatesBeginTransactionAndRollback(): void
    {
        $readerConnection = $this->createReaderConnection();
        $insert = $readerConnection->prepare(
            'INSERT INTO ecomdev_data_streaming_entity (entity_id, sku) VALUES (?, ?)'
        );

        $readerConnection->beginTransaction();
        $insert->executeCommand([1, 'rolled-back']);
        $readerConnection->rollback();

        $this->assertFalse($readerConnection->isInTransaction());
        $this->assertSame([], $this->entityRows());
    }

    #[Test]
    public function executesCommandsWithoutInvokingReadLifecycleHooks(): void
    {
        $this->seedEntities([[1, 'alpha'], [2, 'beta'], [3, 'gamma']]);
        $readerConnection = $this->createReaderConnection();
        $statement = $readerConnection->prepare(
            'DELETE FROM ecomdev_data_streaming_entity WHERE entity_id IN (?, ?)'
        );

        $result = $statement->executeCommand([1, 2]);
        $paddedResult = $statement->withPadding(2)->executeCommand([3]);

        $this->assertSame(2, $result->affectedRows());
        $this->assertSame(1, $paddedResult->affectedRows());
        $this->assertSame([], $this->lifecycle);
        $this->assertSame([], $this->entityRows());
    }

    #[Test]
    public function fetchesRowsAndInvokesLifecycleHooksOnExhaustion(): void
    {
        $this->seedEntities([[1, 'alpha'], [2, 'beta'], [3, 'gamma']]);
        $readerConnection = $this->createReaderConnection();
        $selectIn = $this->objectManager->get(SelectIn::class);
        $statement = $readerConnection->prepareSelect(
            $selectIn->apply(
                $readerConnection->select()
                    ->from('ecomdev_data_streaming_entity', ['entity_id', 'sku'])
                    ->order('entity_id ASC'),
                'entity_id',
                3
            )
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
    public function fetchesAssocRowsAndInvokesLifecycleHooksOnExhaustion(): void
    {
        $this->seedEntities([[1, 'alpha'], [2, 'beta']]);
        $readerConnection = $this->createReaderConnection();
        $statement = $readerConnection->prepare(
            'SELECT entity_id, sku FROM ecomdev_data_streaming_entity ORDER BY entity_id ASC'
        );

        $result = $statement->executeQuery();
        $rows = [];
        while (($row = $result->fetchAssoc()) !== false) {
            $rows[] = $row;
        }

        $this->assertSame(
            [
                ['entity_id' => 1, 'sku' => 'alpha'],
                ['entity_id' => 2, 'sku' => 'beta'],
            ],
            $rows
        );
        $this->assertSame(['before', 'after'], $this->lifecycle);
    }

    #[Test]
    public function returnsFalseOnAllFetchMethodsAfterResultIsExhausted(): void
    {
        $this->seedEntities([[1, 'alpha']]);
        $readerConnection = $this->createReaderConnection();
        $result = $readerConnection->prepare(
            'SELECT entity_id, sku FROM ecomdev_data_streaming_entity ORDER BY entity_id ASC'
        )->executeQuery();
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
        $this->seedEntities([[1, 'alpha'], [2, 'beta']]);
        $readerConnection = $this->createReaderConnection();
        $statement = $readerConnection->prepare(
            'SELECT entity_id, sku FROM ecomdev_data_streaming_entity ORDER BY entity_id ASC'
        );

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
        $readerConnection = $this->createReaderConnection();
        $statement = $readerConnection->prepare(
            'SELECT entity_id FROM ecomdev_data_streaming_entity WHERE entity_id IN (?, ?)'
        )->withPadding(2);

        $this->afterSuccess = function (): void {
            $this->assertSame(['before', 'after'], $this->lifecycle);
        };
        $this->expectExceptionObject(StatementPaddingException::tooManyParameters(2, 3));

        $statement->executeQuery([1, 2, 3]);
    }

    #[Test]
    public function rejectsChangingPaddingWhileReaderQueryResultIsActive(): void
    {
        $this->seedEntities([[1, 'alpha']]);
        $readerConnection = $this->createReaderConnection();
        $statement = $readerConnection->prepare(
            'SELECT entity_id FROM ecomdev_data_streaming_entity WHERE entity_id IN (?, ?)'
        );
        $result = $statement->executeQuery([1, 2]);

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $statement->withPadding(2);
    }

    #[Test]
    public function rejectsExecutingQueryWhileReaderQueryResultIsActive(): void
    {
        $this->seedEntities([[1, 'alpha']]);
        $readerConnection = $this->createReaderConnection();
        $statement = $readerConnection->prepare('SELECT entity_id FROM ecomdev_data_streaming_entity');
        $result = $statement->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $statement->executeQuery();
    }

    #[Test]
    public function rejectsExecutingCommandWhileReaderQueryResultIsActive(): void
    {
        $this->seedEntities([[1, 'alpha']]);
        $readerConnection = $this->createReaderConnection();
        $statement = $readerConnection->prepare('SELECT entity_id FROM ecomdev_data_streaming_entity');
        $result = $statement->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $statement->executeCommand();
    }

    private function createReaderConnection(): Connection
    {
        return $this->objectManager->create(BatchReaderFactory::class)->createConnection(
            $this->pool->acquire(),
            function (): void {
                $this->lifecycle[] = 'before';
            },
            function (): void {
                $this->lifecycle[] = 'after';
            }
        );
    }

    /**
     * Inserts entity fixtures into ecomdev_data_streaming_entity
     *
     * @param list<array{int, string}> $rows
     */
    private function seedEntities(array $rows): void
    {
        $this->database->populateTable(
            'ecomdev_data_streaming_entity',
            ['entity_id', 'sku'],
            $rows
        );
    }

    /**
     * Fetches ordered entity rows from ecomdev_data_streaming_entity
     *
     * @return list<list<mixed>>
     */
    private function entityRows(): array
    {
        return $this->database->tableData(
            'ecomdev_data_streaming_entity',
            ['entity_id', 'sku'],
            order: ['entity_id ASC']
        );
    }
}
