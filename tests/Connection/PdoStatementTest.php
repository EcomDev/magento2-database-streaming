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

namespace EcomDev\DatabaseStreaming\Connection;

use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\ConnectionPool;
use EcomDev\DatabaseStreaming\ConnectionPoolBuilder;
use EcomDev\DatabaseStreaming\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\Exception\ActiveReaderException;
use EcomDev\DatabaseStreaming\Exception\StatementPaddingException;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\DatabaseStreaming\QueryResult;
use EcomDev\DatabaseStreaming\SqlGenerator\IdentifierQuoter;
use EcomDev\DatabaseStreaming\SqlGenerator\SelectBetween;
use EcomDev\DatabaseStreaming\SqlGenerator\SelectIn;
use EcomDev\Magento2TestEssentials\DatabaseUtility;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class PdoStatementTest extends TestCase
{
    private static ?DbContainer $container = null;

    private ConnectionPool $connectionPool;

    private Connection $connection;

    private SelectIn $selectIn;

    private SelectBetween $selectBetween;

    private ?QueryResult $openResult = null;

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
        $objectManager = ObjectManager::new()->withConfiguration(
            DatabaseConfiguration::new(DatabaseContainerFactory::deploymentConfig(self::$container)),
            StreamingConfiguration::new()
        );
        $database = DatabaseUtility::create($objectManager);
        $objectManager->get(ResourceConnection::class)
            ->getConnection()
            ->truncateTable('ecomdev_data_streaming_entity');
        $database->populateTable(
            'ecomdev_data_streaming_entity',
            ['entity_id', 'sku', 'type_id'],
            [
                [10, 'sku-10', 'simple'],
                [20, 'sku-20', 'configurable'],
                [30, 'sku-30', 'simple'],
                [40, 'sku-40', 'simple'],
            ]
        );

        $this->connectionPool = $objectManager->create(ConnectionPoolBuilder::class)->build();
        $this->connection = $this->connectionPool->acquire();
        $quoter = new IdentifierQuoter();
        $this->selectIn = new SelectIn($quoter);
        $this->selectBetween = new SelectBetween($quoter);
    }

    protected function tearDown(): void
    {
        $this->openResult = null;
        $this->connectionPool->release($this->connection);
    }

    #[Test]
    public function executesPreparedCommandAndReturnsAffectedRowsAndLastInsertId(): void
    {
        $insert = $this->connection->prepare(
            'INSERT INTO `ecomdev_data_streaming_entity` (`sku`, `type_id`) VALUES (?, ?)'
        );

        $result = $insert->executeCommand(['sku-alpha', 'simple']);

        $this->assertSame(1, $result->affectedRows());
        $this->assertNotNull($result->lastInsertId());
    }

    #[Test]
    public function executesPreparedSelectRepeatedlyWithSameAndDifferentParameters(): void
    {
        $select = $this->connection->prepareSelect(
            $this->connection->select()
                ->from($this->connection->tableName('ecomdev_data_streaming_entity'), ['entity_id', 'sku'])
                ->where('entity_id = ?', type: Select::TYPE_CONDITION)
        );

        $firstRun = $select->executeQuery([10])->fetchAssoc();
        $secondRunSameParam = $select->executeQuery([10])->fetchAssoc();
        $thirdRunOtherParam = $select->executeQuery([20])->fetchAssoc();

        $this->assertSame(['entity_id' => 10, 'sku' => 'sku-10'], $firstRun);
        $this->assertSame($firstRun, $secondRunSameParam);
        $this->assertSame(['entity_id' => 20, 'sku' => 'sku-20'], $thirdRunOtherParam);
    }

    #[Test]
    public function executesPaddedInQueryWithStrictIntParameters(): void
    {
        $baseSelect = $this->connection->select()
            ->from($this->connection->tableName('ecomdev_data_streaming_entity'), ['entity_id', 'sku'])
            ->order('entity_id ASC');
        $statement = $this->connection->prepareSelect($this->selectIn->apply($baseSelect, 'entity_id', 4))
            ->withPadding(4);

        $rows = $this->fetchAllAssoc($statement->executeQuery([20, 30]));

        $this->assertSame(
            [
                ['entity_id' => 20, 'sku' => 'sku-20'],
                ['entity_id' => 30, 'sku' => 'sku-30'],
            ],
            $rows
        );
    }

    #[Test]
    public function executesSelectBetweenQueryWithInclusiveBounds(): void
    {
        $baseSelect = $this->connection->select()
            ->from(['e' => $this->connection->tableName('ecomdev_data_streaming_entity')], ['entity_id', 'sku'])
            ->order('e.entity_id ASC');
        $statement = $this->connection->prepareSelect($this->selectBetween->apply($baseSelect, 'e.entity_id'));

        $rows = $this->fetchAllAssoc($statement->executeQuery([20, 30]));

        $this->assertSame(
            [
                ['entity_id' => 20, 'sku' => 'sku-20'],
                ['entity_id' => 30, 'sku' => 'sku-30'],
            ],
            $rows
        );
    }

    #[Test]
    public function throwsWhenReExecutingStatementWhileResultIsOpen(): void
    {
        $baseSelect = $this->connection->select()
            ->from($this->connection->tableName('ecomdev_data_streaming_entity'), ['entity_id', 'sku'])
            ->order('entity_id ASC');
        $statement = $this->connection->prepareSelect($this->selectIn->apply($baseSelect, 'entity_id', 2));
        $this->openResult = $statement->executeQuery([10, 20]);
        $this->openResult->fetchAssoc();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $statement->executeQuery([10, 20]);
    }

    #[Test]
    public function throwsWhenExecutingAnotherStatementOnSameConnectionWhileResultIsOpen(): void
    {
        $firstStatement = $this->connection->prepare(
            'SELECT entity_id FROM ecomdev_data_streaming_entity ORDER BY entity_id ASC'
        );
        $secondStatement = $this->connection->prepare(
            'SELECT sku FROM ecomdev_data_streaming_entity ORDER BY entity_id ASC'
        );
        $this->openResult = $firstStatement->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $secondStatement->executeQuery();
    }

    #[Test]
    public function throwsWhenExecutingCommandWhileResultIsOpen(): void
    {
        $selectStatement = $this->connection->prepare('SELECT entity_id FROM ecomdev_data_streaming_entity');
        $deleteStatement = $this->connection->prepare('DELETE FROM ecomdev_data_streaming_entity WHERE entity_id = ?');
        $this->openResult = $selectStatement->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $deleteStatement->executeCommand([10]);
    }

    #[Test]
    public function throwsWhenPreparingStatementWhileResultIsOpen(): void
    {
        $this->openResult = $this->connection
            ->prepare('SELECT entity_id FROM ecomdev_data_streaming_entity')
            ->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $this->connection->prepare('SELECT 1');
    }

    #[Test]
    public function allowsReExecutionAfterPreviousResultIsClosed(): void
    {
        $baseSelect = $this->connection->select()
            ->from($this->connection->tableName('ecomdev_data_streaming_entity'), ['entity_id', 'sku'])
            ->order('entity_id ASC');
        $statement = $this->connection->prepareSelect($this->selectIn->apply($baseSelect, 'entity_id', 2));
        $partialResult = $statement->executeQuery([10, 20]);
        $partialResult->fetchAssoc();
        $partialResult->close();

        $rows = $this->fetchAllAssoc($statement->executeQuery([20, 30]));

        $this->assertSame(
            [
                ['entity_id' => 20, 'sku' => 'sku-20'],
                ['entity_id' => 30, 'sku' => 'sku-30'],
            ],
            $rows
        );
    }

    #[Test]
    public function fetchesRowWithTypedParameterBindings(): void
    {
        $row = $this->connection->prepare('SELECT ?, ?, ?, ?')->executeQuery([42, true, null, 'hello'])->fetchRow();

        $this->assertSame([42, 1, null, 'hello'], $row);
    }

    #[Test]
    public function returnsFalseOnAllFetchMethodsAfterResultIsExhausted(): void
    {
        $result = $this->connection->prepare('SELECT 1')->executeQuery();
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
    public function fetchesSingleColumnValuesUntilExhausted(): void
    {
        $result = $this->connection->prepare('SELECT 7 AS num')->executeQuery();

        $first = $result->fetch(0);
        $second = $result->fetch(0);

        $this->assertSame(7, $first);
        $this->assertFalse($second);
    }

    #[Test]
    public function rejectsNonPositivePaddingCount(): void
    {
        $statement = $this->connection->prepare(
            'SELECT entity_id FROM ecomdev_data_streaming_entity WHERE entity_id IN (?, ?)'
        );

        $this->expectExceptionObject(StatementPaddingException::nonPositiveCount(0));

        $statement->withPadding(0);
    }

    #[Test]
    public function rejectsEmptyParameterListOnPaddedStatement(): void
    {
        $statement = $this->connection->prepare(
            'SELECT entity_id FROM ecomdev_data_streaming_entity WHERE entity_id IN (?, ?)'
        )->withPadding(2);

        $this->expectExceptionObject(StatementPaddingException::emptyParameters());

        $statement->executeQuery([]);
    }

    #[Test]
    public function rejectsExcessParametersOnPaddedStatement(): void
    {
        $statement = $this->connection->prepare(
            'SELECT entity_id FROM ecomdev_data_streaming_entity WHERE entity_id IN (?, ?)'
        )->withPadding(2);

        $this->expectExceptionObject(StatementPaddingException::tooManyParameters(2, 3));

        $statement->executeQuery([1, 2, 3]);
    }

    #[Test]
    public function rejectsChangingPaddingWhileUnbufferedQueryResultIsActive(): void
    {
        $statement = $this->connection->prepare(
            'SELECT entity_id FROM ecomdev_data_streaming_entity WHERE entity_id IN (?, ?)'
        );
        $this->openResult = $statement->executeQuery([10, 20]);

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $statement->withPadding(2);
    }

    /**
     * Collects all associative rows from a query result
     *
     * @return list<array<string, scalar|null>>
     */
    private function fetchAllAssoc(QueryResult $result): array
    {
        $rows = [];
        while (($row = $result->fetchAssoc()) !== false) {
            $rows[] = $row;
        }

        return $rows;
    }
}
