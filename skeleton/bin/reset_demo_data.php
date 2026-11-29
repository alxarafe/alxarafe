#!/usr/bin/env php
<?php

/*
 * Copyright (C) 2024-2026 Rafael San José <rsanjose@alxarafe.com>
 *
 * Reset demo data for alxarafe.com
 *
 * This script truncates the Agenda demo tables and restores the demo accounts.
 * It refuses to run unless demo mode is enabled in config.json.
 *
 * Intended to be run via cron every 30 minutes.
 */

// Resolve paths
$baseDir = realpath(__DIR__ . '/..');
$rootDir = realpath($baseDir . '/..');

// Support the repository demo and an independently installed application.
$autoload = null;
foreach ([$rootDir . '/vendor/autoload.php', $baseDir . '/vendor/autoload.php'] as $candidate) {
    if (is_file($candidate)) {
        $autoload = $candidate;
        break;
    }
}
if ($autoload === null) {
    fwrite(STDERR, "ERROR: Composer autoloader not found. Run composer install first.\n");
    exit(1);
}
require_once $autoload;

// Define constants
if (!defined('APP_PATH')) {
    define('APP_PATH', $baseDir);
}
if (!defined('BASE_PATH')) {
    define('BASE_PATH', is_dir($rootDir . '/public_html') ? $rootDir . '/public_html' : $baseDir . '/public');
}
if (!defined('BASE_URL')) {
    define('BASE_URL', '');
}
if (!defined('ALX_PATH')) {
    define('ALX_PATH', dirname((new ReflectionClass(\Alxarafe\Infrastructure\Persistence\Config::class))->getFileName(), 4));
}

use Alxarafe\Infrastructure\Persistence\Config;
use Alxarafe\Infrastructure\Persistence\Database;
use Modules\Admin\Seeders\UserSeeder;
use Modules\Admin\Service\DemoMode;
use Illuminate\Database\Capsule\Manager as DB;

echo "=== Alxarafe Demo Data Reset ===\n";
echo date('Y-m-d H:i:s') . "\n\n";

// Load configuration
$config = Config::getConfig();
if (!$config || empty($config->db)) {
    echo "ERROR: No config found. Cannot reset data.\n";
    exit(1);
}

if (!DemoMode::isEnabled()) {
    echo "ERROR: Demo mode is disabled. Refusing to reset demo data.\n";
    exit(1);
}

// Initialize database connection
try {
    Database::createConnection($config->db);
} catch (\Throwable $e) {
    echo "ERROR: Cannot connect to database: " . $e->getMessage() . "\n";
    exit(1);
}

try {
    // A fresh demo database needs its schema before the reset can seed it.
    if (!DB::schema()->hasTable('users') && !Config::doRunMigrations()) {
        throw new \RuntimeException('Cannot initialize the demo schema. Check migration diagnostics.');
    }

    // Disable foreign key checks for clean truncation
    DB::statement('SET FOREIGN_KEY_CHECKS = 0');

    // 1. Truncate Agenda tables (in order)
    $tables = [
        'contact_contact_channel',
        'address_contact',
        'contact_channels',
        'addresses',
        'contacts',
    ];

    foreach ($tables as $table) {
        if (DB::schema()->hasTable($table)) {
            DB::table($table)->truncate();
            echo "  Truncated: $table\n";
        } else {
            echo "  Table not found (skipped): $table\n";
        }
    }

    // Re-enable foreign key checks
    DB::statement('SET FOREIGN_KEY_CHECKS = 1');

    echo "\n--- Re-seeding data ---\n\n";

    // 2. Re-seed contact channels (master data)
    echo "Seeding ContactChannelSeeder...\n";
    new \Modules\Agenda\Seeders\ContactChannelSeeder();
    echo "  ContactChannelSeeder completed.\n";

    // 3. Re-seed demo contacts
    echo "Seeding AgendaSeeder...\n";
    new \Modules\Agenda\Seeders\AgendaSeeder();
    echo "  AgendaSeeder completed.\n";

    // 4. Restore admin and demo accounts
    echo "Resetting demo accounts...\n";
    $restored = UserSeeder::resetDemoAccounts();
    echo "  Restored $restored demo accounts.\n";

    echo "\n=== Demo data reset completed successfully! ===\n";
} catch (\Throwable $e) {
    try {
        DB::statement('SET FOREIGN_KEY_CHECKS = 1');
    } catch (\Throwable) {
    }
    echo "\nERROR: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}
