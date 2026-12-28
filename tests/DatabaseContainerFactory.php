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

namespace EcomDev\DatabaseStreaming;

use EcomDev\Magento2TestEssentials\DeploymentConfig;
use EcomDev\Magento2TestEssentials\ObjectManager;
use EcomDev\Magento2TestEssentials\ObjectManager\DatabaseConfiguration;
use EcomDev\Magento2TestEssentials\SchemaUtility;
use EcomDev\TestContainers\MagentoData\DbContainer;
use EcomDev\TestContainers\MagentoData\DbContainerBuilder;

final readonly class DatabaseContainerFactory
{
    public static function create(): DbContainer
    {
        return DbContainerBuilder::mysql()
            ->withMagentoVersion('2.4.9')
            ->build();
    }

    public static function createWithSchema(): DbContainer
    {
        $container = self::create();

        SchemaUtility::create(
            ObjectManager::new()->withConfiguration(
                DatabaseConfiguration::new(self::deploymentConfig($container))
            )
        )->applySchemaFile(__DIR__ . '/fixtures/db_schema.xml');

        return $container;
    }

    public static function deploymentConfig(DbContainer $container): DeploymentConfig
    {
        $settings = $container->getConnectionSettings();

        return DeploymentConfig::new()->withDatabaseConnection(
            $settings->host,
            $settings->user,
            $settings->password,
            $settings->database
        );
    }

    public static function shardedDeploymentConfig(
        DbContainer $defaultContainer,
        DbContainer $shardContainer,
        string $connectionName = 'sales'
    ): DeploymentConfig {
        $shardSettings = $shardContainer->getConnectionSettings();

        return self::deploymentConfig($defaultContainer)
            ->withDatabaseConnection(
                $shardSettings->host,
                $shardSettings->user,
                $shardSettings->password,
                $shardSettings->database,
                $connectionName
            )
            ->withResourceConnection($connectionName, $connectionName);
    }
}
