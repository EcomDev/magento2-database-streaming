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
use EcomDev\DatabaseStreaming\Exception\ConnectionReleasedException;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\DatabaseStreaming\QueryResult;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class MagentoConnectionTest extends TestCase
{
    private static ?DbContainer $container = null;

    private ConnectionPool $pool;

    private ?Connection $activeConnection = null;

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
        $this->pool = $objectManager->create(ConnectionPoolBuilder::class)->build();
    }

    protected function tearDown(): void
    {
        $this->openResult = null;

        $connection = $this->activeConnection;
        $this->activeConnection = null;

        if ($connection !== null && $connection->isInTransaction()) {
            $connection->rollback();
        }
    }

    #[Test]
    public function throwsWhenUsingReleasedConnection(): void
    {
        $connection = $this->pool->acquire();
        $this->pool->release($connection);

        $this->expectExceptionObject(ConnectionReleasedException::alreadyReleased());

        $connection->select();
    }

    #[Test]
    public function throwsWhenBeginningTransactionWhileResultIsOpen(): void
    {
        $connection = $this->pool->acquire();
        $this->openResult = $connection->prepare('SELECT 1')->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $connection->beginTransaction();
    }

    #[Test]
    public function throwsWhenCommittingTransactionWhileResultIsOpen(): void
    {
        $connection = $this->pool->acquire();
        $this->activeConnection = $connection;
        $connection->beginTransaction();
        $this->openResult = $connection->prepare('SELECT 1')->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $connection->commit();
    }

    #[Test]
    public function throwsWhenRollingBackTransactionWhileResultIsOpen(): void
    {
        $connection = $this->pool->acquire();
        $this->activeConnection = $connection;
        $connection->beginTransaction();
        $this->openResult = $connection->prepare('SELECT 1')->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $connection->rollback();
    }

    #[Test]
    public function throwsWhenReleasingConnectionWhileResultIsOpen(): void
    {
        $connection = $this->pool->acquire();
        $this->openResult = $connection->prepare('SELECT 1')->executeQuery();

        $this->expectExceptionObject(ActiveReaderException::activeQueryResult());

        $this->pool->release($connection);
    }
}
