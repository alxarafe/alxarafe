<?php

declare(strict_types=1);

namespace Tests\Feature;

use PDO;
use PHPUnit\Framework\TestCase;

/** Exercises the actual CLI reset and dispatcher against a disposable MySQL database. */
final class DemoLifecycleTest extends TestCase
{
    public function testResetAndAuthenticatedNavigationInIndependentProcesses(): void
    {
        $host = getenv('ALX_DEMO_TEST_HOST');
        if (!$host) {
            self::markTestSkipped('Set ALX_DEMO_TEST_HOST to a disposable local MySQL service.');
        }
        $password = getenv('MARIADB_ROOT_PASSWORD') ?: (getenv('DB_PASS') ?: 'root');
        $pdo = new PDO('mysql:host=' . $host . ';port=3306', 'root', $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $name = 'alx_demo_test_' . bin2hex(random_bytes(6));
        $fixture = sys_get_temp_dir() . '/' . $name;
        mkdir($fixture . '/config', 0700, true);
        symlink(constant('ALX_PATH') . '/skeleton/Modules', $fixture . '/Modules');
        $config = [
            'db' => ['type' => 'mysql', 'host' => $host, 'port' => 3306, 'user' => 'root', 'pass' => $password,
                'name' => $name, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'],
            'main' => ['theme' => 'default', 'language' => 'en'],
            'demo' => ['enabled' => true, 'protect_user_changes' => true, 'readonly_config' => true],
        ];
        file_put_contents($fixture . '/config/config.json', json_encode($config, JSON_THROW_ON_ERROR));
        $pdo->exec('CREATE DATABASE `' . $name . '`');
        try {
            $pdo->exec('USE `' . $name . '`');
            $this->reset($fixture); // no tables yet
            self::assertSame(5, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
            $contacts = (int) $pdo->query('SELECT COUNT(*) FROM contacts')->fetchColumn();
            self::assertGreaterThan(0, $contacts);
            $pdo->exec("INSERT INTO roles (name) VALUES ('Demo audit role')");
            $role = (int) $pdo->lastInsertId();
            $pdo->exec("INSERT INTO permissions (module, controller, action) VALUES ('Agenda', 'Contact', 'index')");
            $permission = (int) $pdo->lastInsertId();
            $pdo->exec("INSERT INTO role_permissions (role_id, permission_id) VALUES ($role, $permission)");
            $pdo->exec("UPDATE users SET role_id = $role WHERE name = 'auditor'");
            $pdo->exec("DELETE FROM users WHERE name = 'tester'");
            $pdo->exec("UPDATE users SET password = 'modified' WHERE name = 'admin'");
            $this->reset($fixture);
            $this->reset($fixture); // already initialized and repeatable
            self::assertSame($contacts, (int) $pdo->query('SELECT COUNT(*) FROM contacts')->fetchColumn());
            self::assertSame($role, (int) $pdo->query("SELECT role_id FROM users WHERE name = 'auditor'")->fetchColumn());
            self::assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM role_permissions WHERE role_id = $role AND permission_id = $permission")->fetchColumn());
            foreach ($pdo->query('SELECT name, password, is_admin FROM users')->fetchAll(PDO::FETCH_ASSOC) as $user) {
                self::assertTrue(password_verify('password', $user['password']));
                self::assertSame($user['name'] === 'admin', (bool) $user['is_admin']);
            }
            $bootstrap = 'require $argv[1] . "/vendor/autoload.php"; define("APP_PATH", $argv[2]); '
                . 'define("ALX_PATH", $argv[1]); define("BASE_PATH", $argv[1] . "/skeleton/public"); '
                . 'define("BASE_URL", "http://localhost"); '
                . '\Alxarafe\Infrastructure\Tools\Debug::initialize(); '
                . '\Alxarafe\Infrastructure\Lib\Trans::initialize(); '
                . '\Alxarafe\Infrastructure\Persistence\Database::createConnection(\Alxarafe\Infrastructure\Persistence\Config::getConfig()->db); ';
            $login = $this->process($bootstrap . 'echo \Alxarafe\Infrastructure\Auth\Auth::login("admin", "password") ? "AUTH_OK" : "AUTH_FAILED";', $fixture);
            self::assertStringContainsString('AUTH_OK', $login);
            $request = $bootstrap . '$u = \Modules\Admin\Model\User::where("name", "admin")->first(); '
                . '$_COOKIE["alxarafe_login_user"] = (string)$u->id; $_COOKIE["alxarafe_login"] = $u->token; '
                . '$_COOKIE["alx_theme"] = "cyberpunk"; ';
            $html = $this->process($request . '\Alxarafe\Infrastructure\Tools\Dispatcher\WebDispatcher::run("FrameworkTest", "Test", "index");', $fixture);
            $dom = new \DOMDocument();
            @$dom->loadHTML($html);
            $xpath = new \DOMXPath($dom);
            self::assertSame(1, $xpath->query('//html/body')->length);
            self::assertSame(1, $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " cyber-rightbar ")]')->length);
            self::assertStringContainsString('<html', $html);
            self::assertStringContainsString('cyber-rightbar', $html);
            self::assertStringNotContainsString('View not found', $html);
            $error = $this->process($request . '\Alxarafe\Infrastructure\Tools\Dispatcher\WebDispatcher::run("Admin", "Error", "index");', $fixture);
            self::assertStringContainsString('/themes/default/css/default.css', $error);
            self::assertStringNotContainsString('cyber-rightbar', $error);
        } finally {
            $pdo->exec('DROP DATABASE `' . $name . '`');
            $this->removeFixture($fixture);
        }
    }

    private function reset(string $fixture): void
    {
        $output = $this->process('define("APP_PATH", $argv[2]); require $argv[1] . "/skeleton/bin/reset_demo_data.php";', $fixture);
        self::assertStringContainsString('reset completed successfully', $output);
    }

    private function process(string $code, string $fixture): string
    {
        $command = implode(' ', array_map('escapeshellarg', [PHP_BINARY, '-r', $code, constant('ALX_PATH'), $fixture])) . ' 2>&1';
        exec($command, $lines, $status);
        $output = implode("\n", $lines);
        self::assertSame(0, $status, $output);
        return $output;
    }

    private function removeFixture(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);
            return;
        }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $this->removeFixture($path . '/' . $entry);
            }
        }
        rmdir($path);
    }
}
