<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ProductionRoutePathTest extends TestCase
{
    private string $fixtureRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtureRoot = sys_get_temp_dir() . '/alxarafe-routes-' . bin2hex(random_bytes(8));
        mkdir($this->fixtureRoot . '/public_html', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->fixtureRoot);
        parent::tearDown();
    }

    public static function layouts(): array
    {
        return [['production', '/tmp'], ['development', '/'], ['production', __DIR__]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('layouts')]
    public function testApplicationModulesResolveFromAppPathNotPublicParent(string $layout, string $cwd): void
    {
        $repo = realpath(__DIR__ . '/../..');
        self::assertNotFalse($repo);

        $script = $this->fixtureRoot . '/check_routes.php';
        $output = $this->fixtureRoot . '/routes.json';

        file_put_contents($script, <<<'PHP'
<?php
[, $repo, $fixture, $output] = $argv;

define('ALX_PATH', $repo);
define('APP_PATH', $repo . '/skeleton');
define('BASE_PATH', $argv[5] === 'development' ? $repo . '/skeleton/public' : $fixture . '/public_html');
chdir($argv[6]);

require $repo . '/vendor/autoload.php';

$routes = \Alxarafe\Infrastructure\Http\Routes::getAllRoutes();
$extra = $fixture . '/extra';
mkdir($extra . '/Admin/Controller', 0777, true);
file_put_contents($extra . '/Admin/Controller/HomeController.php', '<?php');
\Alxarafe\Infrastructure\Http\Routes::addRoutes(['Modules_Extra' => $extra]);
$additional = \Alxarafe\Infrastructure\Http\Routes::getAllRoutes();

file_put_contents($output, json_encode([
    'framework' => $routes['Controller']['FrameworkTest']['Test'] ?? null,
    'admin' => $routes['Controller']['Admin']['Home'] ?? null,
    'override' => $additional['Controller']['Admin']['Home'] ?? null,
    'agenda' => $routes['Controller']['Agenda'] ?? null,
], JSON_THROW_ON_ERROR));
PHP);

        $command = implode(' ', array_map('escapeshellarg', [
            PHP_BINARY,
            $script,
            $repo,
            $this->fixtureRoot,
            $output,
            $layout,
            $cwd,
        ])) . ' 2>&1';

        exec($command, $lines, $exitCode);

        self::assertSame(0, $exitCode, implode("\n", $lines));
        self::assertFileExists($output);

        $data = json_decode((string) file_get_contents($output), true, 512, JSON_THROW_ON_ERROR);

        self::assertNotNull($data['framework'], 'Application module was not discovered');
        self::assertStringContainsString(
            '/skeleton/Modules/FrameworkTest/Controller/TestController.php',
            str_replace('\\', '/', $data['framework'])
        );

        self::assertNotEmpty($data['agenda']);
        self::assertStringContainsString('/extra/Admin/Controller/HomeController.php', $data['override']);
        self::assertNotNull($data['admin'], 'Framework module was not discovered');
        self::assertStringContainsString(
            '/src/Modules/Admin/Controller/HomeController.php',
            str_replace('\\', '/', $data['admin'])
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('layouts')]
    public function testActualIndexBootstrapResolvesBothLayouts(string $layout, string $cwd): void
    {
        $app = $this->fixtureRoot . '/bootstrap';
        mkdir($app . '/skeleton/Modules', 0777, true);
        mkdir($app . '/vendor', 0777, true);
        $public = $layout === 'development' ? $app . '/skeleton/public' : $app . '/public_html';
        mkdir($public, 0777, true);
        file_put_contents($app . '/vendor/autoload.php', '<?php require '
            . var_export(constant('ALX_PATH') . '/vendor/autoload.php', true) . ';');
        $source = file_get_contents(constant('ALX_PATH') . '/skeleton/public/index.php');
        $bootstrap = explode('// Load Configuration and Initialize Services', $source)[0];
        $bootstrap = str_replace('<?php', '<?php define("BASE_URL", "http://localhost");', $bootstrap);
        file_put_contents($public . '/index.php', $bootstrap . 'echo json_encode([BASE_PATH, APP_PATH, ALX_PATH]);');
        $command = implode(' ', array_map('escapeshellarg', [
            PHP_BINARY, '-r', 'chdir($argv[1]); require $argv[2];', $cwd, $public . '/index.php',
        ]));
        exec($command, $lines, $code);
        self::assertSame(0, $code);
        self::assertSame([$public, $app . '/skeleton', constant('ALX_PATH')], json_decode(implode("\n", $lines), true));
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory . '/' . $item;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }

        rmdir($directory);
    }
}
