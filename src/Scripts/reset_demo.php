<?php

/*
 * Copyright (C) 2024-2026 Rafael San José <rsanjose@alxarafe.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

declare(strict_types=1);

namespace Alxarafe\Scripts;

/**
 * Reset Demo Script.
 * Use this to completely reset the Alxarafe database to a clean demo state.
 * It will drop all tables, run migrations, and execute all seeders.
 * 
 * CRON Usage (example): 0 0 * * * php /path/to/alxarafe/src/Scripts/reset_demo.php
 */

require __DIR__ . '/../../vendor/autoload.php';

use Alxarafe\Infrastructure\Persistence\Config;
use Alxarafe\Infrastructure\Persistence\Database;
use Alxarafe\Infrastructure\Lib\Messages;
use Alxarafe\Infrastructure\Lib\Trans;

// Define base paths if not already defined (CLI execution)
if (!defined('ALX_PATH')) {
    $alxPath = realpath(__DIR__ . '/../../');
    if (!$alxPath && is_dir(__DIR__ . '/../../src/Core')) {
        $alxPath = dirname(__DIR__, 2);
    }
    define('ALX_PATH', $alxPath ?: dirname(__DIR__, 2));
}

// Detection logic for APP_PATH (where config.json lives)
if (!defined('APP_PATH')) {
    $skeletonPath = ALX_PATH . '/skeleton';
    $configInRoot = ALX_PATH . '/config/config.json';
    $configInSkeleton = $skeletonPath . '/config/config.json';

    if (file_exists($configInSkeleton)) {
        define('APP_PATH', realpath($skeletonPath) ?: $skeletonPath);
    } elseif (file_exists($configInRoot)) {
        define('APP_PATH', ALX_PATH);
    } else {
        // Fallback to skeleton if it exists, otherwise root
        $appPath = is_dir($skeletonPath) ? $skeletonPath : ALX_PATH;
        define('APP_PATH', realpath($appPath) ?: $appPath);
    }
}

if (!defined('BASE_PATH')) {
    $basePath = realpath(APP_PATH . '/public');
    define('BASE_PATH', $basePath ?: APP_PATH . '/public');
}

echo "Starting Alxarafe Demo Reset..." . PHP_EOL;

$config = Config::getConfig(true);
if (!$config || !isset($config->db)) {
    $configFile = Config::getConfigFilename();
    echo "Error: Configuration (config.json) not found or database not configured." . PHP_EOL;
    echo "Attempted to load from: " . $configFile . PHP_EOL;
    
    if (!file_exists($configFile)) {
        echo "The file does not exist at that path. Note: config.json is ignored by git and must be created manually." . PHP_EOL;
    }
    
    echo "Current Environment:" . PHP_EOL;
    echo " - ALX_PATH: " . (defined('ALX_PATH') ? ALX_PATH : 'Undefined') . PHP_EOL;
    echo " - APP_PATH: " . (defined('APP_PATH') ? APP_PATH : 'Undefined') . PHP_EOL;
    echo " - BASE_PATH: " . (defined('BASE_PATH') ? BASE_PATH : 'Undefined') . PHP_EOL;
    
    // Check common locations to help the user
    $candidates = [
        ALX_PATH . '/config/config.json',
        ALX_PATH . '/skeleton/config/config.json'
    ];
    echo "Checked locations:" . PHP_EOL;
    foreach ($candidates as $c) {
        $exists = file_exists($c) ? "[EXISTS]" : "[MISSING]";
        echo " - $exists $c" . PHP_EOL;
    }
    exit(1);
}

if (!\Modules\Admin\Service\DemoMode::isEnabled()) {
    fwrite(STDERR, "Demo mode is disabled. Refusing to reset the database.\n");
    exit(1);
}

try {
    echo "Connecting to database: {$config->db->name}..." . PHP_EOL;
    $db = Database::createConnection($config->db);
    $schema = $db->getConnection()->getSchemaBuilder();

    echo "Dropping all existing tables..." . PHP_EOL;
    $db->getConnection()->statement('SET FOREIGN_KEY_CHECKS = 0');
    $schema->dropAllTables();
    echo "Done." . PHP_EOL;

    echo "Running migrations..." . PHP_EOL;
    if (Config::doRunMigrations()) {
        echo "Migrations completed successfully." . PHP_EOL;
    } else {
        echo "Warning: Some migrations might have failed. Errors:" . PHP_EOL;
        foreach (Messages::getMessages() as $message) {
            if ($message['type'] === 'danger') {
                echo " - " . $message['text'] . PHP_EOL;
            }
        }
    }

    echo "Running seeders (demo data)..." . PHP_EOL;
    if (Config::runSeeders()) {
        echo "Seeders completed successfully." . PHP_EOL;
    } else {
        echo "Warning: Some seeders might have failed. Errors:" . PHP_EOL;
        foreach (Messages::getMessages() as $message) {
            if ($message['type'] === 'danger') {
                echo " - " . $message['text'] . PHP_EOL;
            }
        }
    }

    $db->getConnection()->statement('SET FOREIGN_KEY_CHECKS = 1');

    echo "Resetting Markdown showcase file..." . PHP_EOL;
    $defaultShowcase = APP_PATH . '/data/default_showcase.md';
    $targetShowcase = APP_PATH . '/data/test_markdown.md';
    $demoDataYaml = APP_PATH . '/var/demo_data.yaml';
    
    if (file_exists($defaultShowcase)) {
        if (@copy($defaultShowcase, $targetShowcase)) {
            echo "Markdown showcase reset correctly." . PHP_EOL;
        } else {
            echo "Warning: Failed to copy default_showcase.md to test_markdown.md." . PHP_EOL;
        }
    } else {
        echo "Warning: default_showcase.md not found at {$defaultShowcase}." . PHP_EOL;
    }

    if (file_exists($demoDataYaml)) {
        if (@unlink($demoDataYaml)) {
            echo "Temporary demo data (YAML) cleared." . PHP_EOL;
        } else {
            echo "Warning: Failed to delete {$demoDataYaml}." . PHP_EOL;
        }
    }

    echo "Alxarafe Demo Reset completed successfully at " . date('Y-m-d H:i:s') . PHP_EOL;
} catch (\Throwable $e) {
    if (isset($db)) {
        $db->getConnection()->statement('SET FOREIGN_KEY_CHECKS = 1');
    }
    echo "CRITICAL ERROR: " . $e->getMessage() . PHP_EOL;
    echo $e->getTraceAsString() . PHP_EOL;
    exit(1);
}
