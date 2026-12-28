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

use EcomDev\DatabaseStreaming\BatchUpdater\Reader\BatchReaderFactory;
use EcomDev\DatabaseStreaming\Connection;
use EcomDev\DatabaseStreaming\ConnectionPoolBuilder;
use EcomDev\DatabaseStreaming\DatabaseContainerFactory;
use EcomDev\DatabaseStreaming\Exception\ConnectionConfigurationNotFoundException;
use EcomDev\DatabaseStreaming\Exception\InvalidPoolCapacityException;
use EcomDev\DatabaseStreaming\Exception\OpenTransactionException;
use EcomDev\DatabaseStreaming\ObjectManager\StreamingConfiguration;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\TestContainers\MagentoData\DbContainer;
use Magento\Framework\App\ResourceConnection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('slow')]
class MagentoConnectionPoolTest extends TestCase
{
    private static ?DbContainer $container = null;

    private static ?DbContainer $salesContainer = null;

    private ObjectManager $objectManager;

    public static function setUpBeforeClass(): void
    {
        self::$container = DatabaseContainerFactory::createWithSchema();
        self::$salesContainer = DatabaseContainerFactory::create();
    }

    public static function tearDownAfterClass(): void
    {
        self::$container = null;
        self::$salesContainer = null;
    }

    protected function setUp(): void
    {
        $deploymentConfig = DatabaseContainerFactory::shardedDeploymentConfig(self::$container, self::$salesContainer)
            ->withResourceConnection('missing', 'missing');

        $this->objectManager = ObjectManager::new()->withConfiguration(
            DatabaseConfiguration::new($deploymentConfig)->withSharding('sales'),
            StreamingConfiguration::new()
        );
    }

    #[Test]
    public function acquiresDistinctConnectionsWhenHeldConcurrently(): void
    {
        $pool = $this->createPool(maxIdleConnections: 2);

        $first = $pool->acquire();
        $second = $pool->acquire();

        $this->assertNotSame($this->connectionId($first), $this->connectionId($second));
    }

    #[Test]
    public function reusesAutoReleasedConnectionFromIdlePool(): void
    {
        $pool = $this->createPool(maxIdleConnections: 1);
        $first = $pool->acquire();
        $firstId = $this->connectionId($first);
        unset($first);

        $reused = $pool->acquire();

        $this->assertSame($firstId, $this->connectionId($reused));
        $this->assertSame(0, $pool->idleCount());
    }

    #[Test]
    public function capsIdlePoolAtMaxIdleConnections(): void
    {
        $pool = $this->createPool(maxIdleConnections: 1);
        $first = $pool->acquire();
        $second = $pool->acquire();

        unset($first, $second);

        $this->assertSame(1, $pool->idleCount());
    }

    #[Test]
    public function createsSeparatePoolsForShardedConnectionNames(): void
    {
        $defaultPool = $this->createPool(connectionName: 'default', maxIdleConnections: 2);
        $salesPool = $this->createPool(connectionName: 'sales', maxIdleConnections: 2);
        $defaultConnection = $defaultPool->acquire();
        $salesConnection = $salesPool->acquire();
        $defaultHostname = $this->hostname($defaultConnection);
        $salesHostname = $this->hostname($salesConnection);

        unset($defaultConnection, $salesConnection);

        $this->assertSame(1, $defaultPool->idleCount());
        $this->assertSame(1, $salesPool->idleCount());
        $this->assertNotSame($defaultHostname, $salesHostname);
    }

    #[Test]
    public function throwsOpenTransactionExceptionWhenReleasingConnectionWithActiveTransaction(): void
    {
        $connection = $this->createPool()->acquire();
        $connection->beginTransaction();

        $this->expectExceptionObject(OpenTransactionException::onRelease());

        unset($connection);
    }

    #[Test]
    public function ignoresDuplicateAndForeignConnectionReleases(): void
    {
        $pool = $this->createPool();
        $connection = $pool->acquire();
        $foreign = $this->objectManager->create(BatchReaderFactory::class)->createConnection(
            $connection,
            static function (): void {
            },
            static function (): void {
            }
        );

        $pool->release($connection);
        $pool->release($connection);
        $pool->release($foreign);

        $this->assertSame(1, $pool->idleCount());
    }

    #[Test]
    public function builderRejectsNegativeMaxIdleConnections(): void
    {
        $builder = $this->objectManager->create(ConnectionPoolBuilder::class);

        $this->expectExceptionObject(InvalidPoolCapacityException::negativeMaxIdleConnections(-1));

        $builder->withMaxIdleConnections(-1);
    }

    #[Test]
    public function poolRejectsNegativeMaxIdleConnectionsDirectly(): void
    {
        $this->expectExceptionObject(InvalidPoolCapacityException::negativeMaxIdleConnections(-1));

        $this->objectManager->create(
            MagentoConnectionPool::class,
            [
                'connectionName' => ResourceConnection::DEFAULT_CONNECTION,
                'maxIdleConnections' => -1,
            ]
        );
    }

    #[Test]
    public function throwsWhenConnectionConfigurationIsMissing(): void
    {
        $pool = $this->createPool(connectionName: 'missing');

        $this->expectExceptionObject(ConnectionConfigurationNotFoundException::forConnection('missing'));

        $pool->acquire();
    }

    #[Test]
    public function builderCreatesIsolatedPoolConfiguredWithConnectionNameAndMaxIdleConnections(): void
    {
        $defaultConnection = $this->createPool(connectionName: 'default')->acquire();
        $pool = $this->objectManager->create(ConnectionPoolBuilder::class)
            ->withConnectionName('sales')
            ->withMaxIdleConnections(1)
            ->build();
        $first = $pool->acquire();
        $second = $pool->acquire();
        $defaultHostname = $this->hostname($defaultConnection);
        $salesHostname = $this->hostname($first);

        unset($first, $second);

        $this->assertNotSame($defaultHostname, $salesHostname);
        $this->assertSame(1, $pool->idleCount());
    }

    private function connectionId(Connection $connection): int
    {
        return (int)$connection->prepare('SELECT CONNECTION_ID()')->executeQuery()->fetch();
    }

    private function hostname(Connection $connection): string
    {
        return (string)$connection->prepare('SELECT @@hostname')->executeQuery()->fetch();
    }

    private function createPool(string $connectionName = 'default', int $maxIdleConnections = 10): MagentoConnectionPool
    {
        return $this->objectManager->create(
            MagentoConnectionPool::class,
            [
                'connectionName' => $connectionName,
                'maxIdleConnections' => $maxIdleConnections,
            ]
        );
    }
}
