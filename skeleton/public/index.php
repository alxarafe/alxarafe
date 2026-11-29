<?php

// 1. Resolve Autoloader (Support multiple folder structures)
$autoloadPaths = [
    __DIR__ . '/../../vendor/autoload.php', // Local dev (skeleton/public/../../vendor)
    __DIR__ . '/../vendor/autoload.php',    // Standard deployment (public_html/../vendor)
    __DIR__ . '/vendor/autoload.php',       // Flat deployment
];

$found = false;
foreach ($autoloadPaths as $path) {
    if (file_exists($path)) {
        require_once $path;
        $found = true;
        break;
    }
}

if (!$found) {
    http_response_code(500);
    die("Fatal Error: vendor/autoload.php not found. Please run 'composer install'. Checked: " . implode(', ', $autoloadPaths));
}


use Alxarafe\Infrastructure\Tools\Dispatcher\WebDispatcher;
use Alxarafe\Infrastructure\Tools\Dispatcher\ApiDispatcher;
use Alxarafe\Infrastructure\Persistence\Config;
use Alxarafe\Infrastructure\Lib\Trans;
use Alxarafe\Infrastructure\Persistence\Database;
use Alxarafe\Infrastructure\Tools\Debug;

// Define base paths
if (!defined('BASE_PATH')) {
    define('BASE_PATH', __DIR__); // skeleton/public or public_html
}

// 1. Resolve APP_PATH (The application root)
if (!defined('APP_PATH')) {
    $appCandidates = [
        __DIR__ . '/../skeleton', // Deployed layout: public_html/../skeleton
        __DIR__ . '/..',          // Local development and standard deployments
        __DIR__,                  // Flat deployments where the app root is public
    ];

    $appPath = null;
    foreach ($appCandidates as $candidate) {
        $resolved = realpath($candidate);
        if ($resolved !== false && (is_dir($resolved . '/Modules') || is_dir($resolved . '/config'))) {
            $appPath = $resolved;
            break;
        }
    }

    define('APP_PATH', $appPath ?? (realpath(__DIR__ . '/..') ?: dirname(__DIR__)));
}

// 2. Resolve ALX_PATH (The framework root)
if (!defined('ALX_PATH')) {
    // Derive the framework root from its loaded class, including Composer installations.
    define('ALX_PATH', dirname((new ReflectionClass(WebDispatcher::class))->getFileName(), 5));
}

// 3. Define other constants
if (!defined('BASE_URL')) {
    define('BASE_URL', \Alxarafe\Infrastructure\Lib\Functions::getUrl());
}

// Load Configuration and Initialize Services
$config = Config::getConfig();

// Temporary App Branding (User Request)
if ($config && isset($config->main)) {
    $config->main->appName = 'Alxarafe';
    $config->main->appIcon = 'fas fa-cubes';
}

// Bootstrapping
Debug::initialize();
Trans::initialize();

if ($config && isset($config->main->language)) {
    Trans::setLang($config->main->language);
}

// Check if assets are installed. If not, try to install them.
// This is useful for Docker environments and production where some folders might be missing.
if (!file_exists(__DIR__ . '/themes/default/css/default.css') || !is_dir(__DIR__ . '/css')) {
    // Only attempt in specific environments or if source is available?
    // We already checked APP_PATH and ALX_PATH exist in production.
    if (class_exists(\Alxarafe\Scripts\ComposerScripts::class)) {
        // We'll use a mocked IO for runtime execution
        $io = new class {
            public function write($msg)
            {
                error_log("[AssetAutoPublish] " . $msg);
            }
            public function getIO()
            {
                return $this;
            }
        };

        // Wrap in a mock event
        $event = new class($io) {
            private $io;
            public function __construct($io)
            {
                $this->io = $io;
            }
            public function getIO()
            {
                return $this->io;
            }
        };

        error_log("Assets missing. Triggering auto-publication...");
        \Alxarafe\Scripts\ComposerScripts::postUpdate($event);
    }
}

// 4. Auto-installation on first run (Database)
if ($config && isset($config->db->name) && !empty($config->db->name)) {
    try {
        if (Database::checkDatabaseConnection($config->db, true)) {
            Database::createConnection($config->db);
            if (!Database::schema()->hasTable('users')) {
                error_log("[AutoInstall] Database tables missing. Running auto-migrations and seeders...");
                Config::doRunMigrations();
                Config::runSeeders();
                error_log("[AutoInstall] Auto-installation completed successfully.");
            }
        }
    } catch (Throwable $e) {
        error_log("[AutoInstall] Auto-migration check failed or skipped: " . $e->getMessage());
    }
}

// Load Routes
$routesPath = constant('APP_PATH') . '/routes.php';
$configRoutesPath = constant('APP_PATH') . '/config/routes.php';
if (file_exists($configRoutesPath)) {
    require_once $configRoutesPath;
} elseif (file_exists($routesPath)) {
    require_once $routesPath;
}

// Simple Routing
if (php_sapi_name() === 'cli') {
    $module = $argv[1] ?? 'FrameworkTest';
    $controller = $argv[2] ?? 'Test';
    $method = $argv[3] ?? 'index';
} else {
    // Try Router first, but only if no module is explicitly provided in the query string
    $match = !isset($_GET['module']) ? \Alxarafe\Infrastructure\Http\Router::match($_SERVER['REQUEST_URI']) : null;
    if ($match) {
        $module = $match['module'];
        $controller = $match['controller'];
        $method = $match['action'];
        // Merge params into $_GET for transparency
        $_GET = array_merge($_GET, $match['params']);
    } else {
        $module = $_GET['module'] ?? 'FrameworkTest';
        $controller = $_GET['controller'] ?? 'Test';
        $method = $_GET['method'] ?? 'index';
    }
}

try {
    WebDispatcher::run($module, $controller, $method);
} catch (Throwable $e) {
    if (class_exists(\Modules\Admin\Controller\ErrorController::class) && !headers_sent() && !isset($_GET['err'])) {
        $trace = $e->getTraceAsString();
        $url = \Modules\Admin\Controller\ErrorController::url() . '&message=' . urlencode($e->getMessage()) . '&trace=' . urlencode($trace) . '&err=1';
        \Alxarafe\Infrastructure\Lib\Functions::httpRedirect($url);
    }

    echo "<h1>Error Fatal en la Aplicación</h1>";
    echo "<pre>" . $e->getMessage() . "</pre>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}
