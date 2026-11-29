<?php

declare(strict_types=1);

namespace Tests\Unit;

use Alxarafe\Infrastructure\Persistence\Config;
use Alxarafe\Infrastructure\Auth\Auth;
use Illuminate\Database\Capsule\Manager as Capsule;
use Modules\Admin\Model\User;
use Modules\Admin\Seeders\UserSeeder;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DemoUserResetTest extends TestCase
{
    private const ACCOUNTS = [
        'admin' => ['email' => 'admin@alxarafe.com', 'is_admin' => true],
        'user' => ['email' => 'user@alxarafe.com', 'is_admin' => false],
        'tester' => ['email' => 'tester@alxarafe.com', 'is_admin' => false],
        'gestor' => ['email' => 'gestor@alxarafe.com', 'is_admin' => false],
        'auditor' => ['email' => 'auditor@alxarafe.com', 'is_admin' => false],
    ];

    private Capsule $database;

    protected function setUp(): void
    {
        parent::setUp();

        $property = new \ReflectionProperty(Config::class, 'config');
        $property->setValue(null, (object) ['demo' => (object) ['enabled' => true]]);

        $this->database = new Capsule();
        $this->database->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->database->setAsGlobal();
        $this->database->bootEloquent();

        $this->database->schema()->create('roles', function ($table): void {
            $table->increments('id');
            $table->string('name')->unique();
            $table->string('description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        $this->database->schema()->create('users', function ($table): void {
            $table->increments('id');
            $table->string('name')->unique();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('token')->nullable();
            $table->boolean('is_admin')->default(false);
            $table->unsignedInteger('role_id')->nullable();
            $table->string('language')->nullable();
            $table->string('timezone')->nullable();
            $table->string('theme')->nullable();
            $table->string('default_page')->nullable();
            $table->string('avatar')->nullable();
            $table->timestamps();
        });
    }

    public function testResetCreatesAllDocumentedAccountsFromEmptyTable(): void
    {
        self::assertSame(5, UserSeeder::resetDemoAccounts());
        self::assertSame(5, User::query()->count());

        foreach (self::ACCOUNTS as $name => $account) {
            $row = $this->database->table('users')->where('email', $account['email'])->first();

            self::assertNotNull($row, "Missing demo account {$account['email']}");
            self::assertSame($name, $row->name);
            self::assertSame($account['is_admin'], (bool) $row->is_admin);
            self::assertTrue(password_verify('password', $row->password));
        }
    }

    public function testResetRestoresCredentialsAndKeepsRoleAndPreferences(): void
    {
        $roleId = $this->database->table('roles')->insertGetId([
            'name' => 'Demo role',
            'description' => 'Preserved by the demo reset',
            'active' => true,
        ]);

        $admin = User::create([
            'name' => 'admin',
            'email' => 'admin@alxarafe.com',
            'password' => 'not-the-demo-password',
            'is_admin' => false,
            'role_id' => $roleId,
            'language' => 'es',
            'timezone' => 'Europe/Madrid',
            'theme' => 'cyberpunk',
            'default_page' => 'module=Agenda',
        ]);

        self::assertSame(5, UserSeeder::resetDemoAccounts());

        $admin->refresh();
        self::assertSame('admin', $admin->name);
        self::assertSame('admin@alxarafe.com', $admin->email);
        self::assertTrue($admin->is_admin);
        self::assertTrue(password_verify('password', $admin->password));
        self::assertSame($roleId, $admin->role_id);
        self::assertSame('es', $admin->language);
        self::assertSame('Europe/Madrid', $admin->timezone);
        self::assertSame('cyberpunk', $admin->theme);
        self::assertSame('module=Agenda', $admin->default_page);
    }

    public function testResetIsIdempotent(): void
    {
        self::assertSame(5, UserSeeder::resetDemoAccounts());
        self::assertSame(5, UserSeeder::resetDemoAccounts());
        self::assertSame(5, User::query()->count());

        foreach (self::ACCOUNTS as $account) {
            self::assertSame(1, User::query()->where('email', $account['email'])->count());
        }
    }

    public function testResetRefusesOutsideDemoMode(): void
    {
        (new \ReflectionProperty(Config::class, 'config'))->setValue(null, (object) []);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Demo mode is disabled');
        UserSeeder::resetDemoAccounts();
    }

    public function testMissingAccountIsRestoredAndCanAuthenticate(): void
    {
        UserSeeder::resetDemoAccounts();
        User::query()->where('name', 'tester')->delete();
        self::assertSame(5, UserSeeder::resetDemoAccounts());
        self::assertTrue(Auth::login('tester', 'password'));
        self::assertFalse(Auth::login('tester', 'incorrect'));
        $routes = \Alxarafe\Infrastructure\Http\Routes::getAllRoutes();
        self::assertArrayHasKey('Test', $routes['Controller']['FrameworkTest']);
        self::assertTrue(class_exists(explode('|', $routes['Controller']['FrameworkTest']['Test'])[0]));
    }

    public function testBothCliEntryPointsRejectNonDemoConfigurationBeforeConnecting(): void
    {
        $fixture = sys_get_temp_dir() . '/alx-reset-guard-' . bin2hex(random_bytes(8));
        mkdir($fixture . '/config', 0777, true);
        file_put_contents($fixture . '/config/config.json', json_encode([
            'db' => ['host' => 'invalid.invalid'],
            'demo' => ['enabled' => false],
        ], JSON_THROW_ON_ERROR));
        try {
            foreach (['skeleton/bin/reset_demo_data.php', 'src/Scripts/reset_demo.php'] as $script) {
                $command = implode(' ', array_map('escapeshellarg', [
                    PHP_BINARY, '-r', 'define("APP_PATH", $argv[1]); require $argv[2];',
                    $fixture, constant('ALX_PATH') . '/' . $script,
                ])) . ' 2>&1';
                $lines = [];
                exec($command, $lines, $code);
                self::assertSame(1, $code, implode("\n", $lines));
                self::assertStringContainsString('Demo mode is disabled', implode("\n", $lines));
                self::assertStringNotContainsString('Connecting to database', implode("\n", $lines));
            }
        } finally {
            unlink($fixture . '/config/config.json');
            rmdir($fixture . '/config');
            rmdir($fixture);
        }
    }

    public function testLateNameConflictRollsBackAllAccountChanges(): void
    {
        $admin = User::create(['name' => 'admin', 'email' => 'admin@alxarafe.com', 'password' => password_hash('changed', PASSWORD_BCRYPT)]);
        User::create(['name' => 'tester', 'email' => 'unrelated@example.com', 'password' => 'unrelated']);
        try {
            UserSeeder::resetDemoAccounts();
            self::fail('Expected conflicting tester account');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('tester', $e->getMessage());
        }
        self::assertSame(2, User::query()->count());
        self::assertTrue(password_verify('changed', $admin->fresh()->password));
    }

    public function testResetReportsNameConflictsWithoutModifyingData(): void
    {
        User::create([
            'name' => 'admin',
            'email' => 'someone-else@example.com',
            'password' => 'password',
        ]);

        try {
            UserSeeder::resetDemoAccounts();
            self::fail('Expected a name conflict to be reported');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('admin', $e->getMessage());
            self::assertStringContainsString('someone-else@example.com', $e->getMessage());
        }

        self::assertSame(1, User::query()->count());
        self::assertSame(0, User::query()->where('email', 'admin@alxarafe.com')->count());
    }
}
