<?php

namespace Tests\Unit;

use Alxarafe\Infrastructure\Auth\Auth;
use Alxarafe\Infrastructure\Auth\PreferenceResolver;
use Alxarafe\Infrastructure\Lib\Trans;
use Alxarafe\Infrastructure\Persistence\Config;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Schema\Blueprint;
use Modules\Admin\Model\User;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;

class PreferenceResolverTest extends TestCase
{
    private mixed $originalConfig;

    protected function setUp(): void
    {
        parent::setUp();

        $_COOKIE = [];
        Auth::$user = null;

        $configProperty = (new ReflectionClass(Config::class))->getProperty('config');
        $this->originalConfig = $configProperty->getValue();
        $configProperty->setValue(null, (object) [
            'main' => (object) ['theme' => 'alternative', 'language' => 'es'],
        ]);

        $database = new Capsule();
        $database->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $database->setAsGlobal();
        $database->bootEloquent();
        $database->schema()->create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->string('token')->nullable();
            $table->string('theme')->nullable();
            $table->string('language')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        $_COOKIE = [];
        Auth::$user = null;
        (new ReflectionClass(Config::class))->getProperty('config')->setValue(null, $this->originalConfig);
        parent::tearDown();
    }

    public function testResolutionUsesCookieThenUserThenSystem(): void
    {
        $user = $this->user('cyberpunk', 'en');

        $_COOKIE[PreferenceResolver::THEME_COOKIE] = 'high-contrast';
        $_COOKIE[PreferenceResolver::LANGUAGE_COOKIE] = 'fr';
        self::assertSame('high-contrast', PreferenceResolver::theme($user));
        self::assertSame('fr', PreferenceResolver::language($user));

        $_COOKIE = [];
        self::assertSame('cyberpunk', PreferenceResolver::theme($user));
        self::assertSame('en', PreferenceResolver::language($user));

        self::assertSame('alternative', PreferenceResolver::theme());
        self::assertSame('es', PreferenceResolver::language());
    }

    public function testInvalidValuesAreIgnoredAndSafeFallbacksRemainAvailable(): void
    {
        $user = $this->user('missing-theme', 'missing-language');
        $_COOKIE[PreferenceResolver::THEME_COOKIE] = '../invalid';
        $_COOKIE[PreferenceResolver::LANGUAGE_COOKIE] = '../invalid';

        self::assertSame('alternative', PreferenceResolver::theme($user));
        self::assertSame('es', PreferenceResolver::language($user));

        $this->setGlobalPreferences('missing-theme', 'missing-language');
        self::assertSame('default', PreferenceResolver::theme($user));
        self::assertSame(Trans::FALLBACK_LANG, PreferenceResolver::language($user));
    }

    public function testAnonymousChangesOnlyTheRequestedCookie(): void
    {
        self::assertTrue(PreferenceResolver::setTheme('cyberpunk'));
        self::assertSame('cyberpunk', $_COOKIE[PreferenceResolver::THEME_COOKIE]);
        self::assertArrayNotHasKey(PreferenceResolver::LANGUAGE_COOKIE, $_COOKIE);

        self::assertTrue(PreferenceResolver::setLanguage('en'));
        self::assertSame('cyberpunk', $_COOKIE[PreferenceResolver::THEME_COOKIE]);
        self::assertSame('en', $_COOKIE[PreferenceResolver::LANGUAGE_COOKIE]);
    }

    public function testAuthenticatedChangesPersistAndKeepPreferencesIndependent(): void
    {
        $user = $this->persistedUser('alternative', 'es');

        self::assertTrue(PreferenceResolver::setTheme('cyberpunk', $user));
        self::assertSame('cyberpunk', $user->fresh()->theme);
        self::assertSame('cyberpunk', $_COOKIE[PreferenceResolver::THEME_COOKIE]);
        self::assertSame('es', $user->fresh()->language);

        self::assertTrue(PreferenceResolver::setLanguage('en', $user));
        self::assertSame('en', $user->fresh()->language);
        self::assertSame('en', $_COOKIE[PreferenceResolver::LANGUAGE_COOKIE]);
        self::assertSame('cyberpunk', $user->fresh()->theme);
    }

    public function testLoginDiscardsAnonymousPreferencesAndLogoutReturnsToSystem(): void
    {
        $user = $this->persistedUser('cyberpunk', 'en');
        $_COOKIE[PreferenceResolver::THEME_COOKIE] = 'high-contrast';
        $_COOKIE[PreferenceResolver::LANGUAGE_COOKIE] = 'fr';

        Auth::setLoginCookie($user->id);

        self::assertSame('cyberpunk', $_COOKIE[PreferenceResolver::THEME_COOKIE]);
        self::assertSame('en', $_COOKIE[PreferenceResolver::LANGUAGE_COOKIE]);

        Auth::logout();

        self::assertArrayNotHasKey(PreferenceResolver::THEME_COOKIE, $_COOKIE);
        self::assertArrayNotHasKey(PreferenceResolver::LANGUAGE_COOKIE, $_COOKIE);
        self::assertSame('alternative', PreferenceResolver::theme());
        self::assertSame('es', PreferenceResolver::language());
    }

    public function testInvalidChangesDoNotPersistOrWriteCookies(): void
    {
        $user = $this->persistedUser('alternative', 'es');

        self::assertFalse(PreferenceResolver::setTheme('missing-theme', $user));
        self::assertFalse(PreferenceResolver::setLanguage('missing-language', $user));
        self::assertSame('alternative', $user->fresh()->theme);
        self::assertSame('es', $user->fresh()->language);
        self::assertSame([], $_COOKIE);
    }

    public function testPersonalChangesNeverModifyGlobalConfiguration(): void
    {
        $before = serialize(Config::getConfig());
        $user = $this->persistedUser('alternative', 'es');

        PreferenceResolver::setTheme('cyberpunk');
        PreferenceResolver::setLanguage('en', $user);

        self::assertSame($before, serialize(Config::getConfig()));
        self::assertStringNotContainsString('Config::setConfig', file_get_contents(
            __DIR__ . '/../../src/Modules/Admin/Controller/AuthController.php'
        ));
    }

    private function user(string $theme, string $language): User
    {
        $user = new User();
        $user->theme = $theme;
        $user->language = $language;
        return $user;
    }

    private function persistedUser(string $theme, string $language): User
    {
        $user = $this->user($theme, $language);
        $user->name = uniqid('preference-user-', true);
        $user->email = $user->name . '@example.test';
        $user->password = 'not-used';
        $user->save();
        return $user;
    }

    private function setGlobalPreferences(string $theme, string $language): void
    {
        $config = new stdClass();
        $config->main = (object) ['theme' => $theme, 'language' => $language];
        (new ReflectionClass(Config::class))->getProperty('config')->setValue(null, $config);
    }
}
