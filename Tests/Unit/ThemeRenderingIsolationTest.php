<?php

declare(strict_types=1);

namespace Tests\Unit;

use Alxarafe\Infrastructure\Auth\Auth;
use Alxarafe\Infrastructure\Auth\PreferenceResolver;
use Alxarafe\Infrastructure\Lib\Functions;
use Alxarafe\Infrastructure\Persistence\Template;
use Modules\Admin\Model\User;
use PHPUnit\Framework\TestCase;

final class ThemeRenderingIsolationTest extends TestCase
{
    /** @var list<string> */
    private array $cacheBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->cacheBefore = $this->cacheFiles();
        unset($_COOKIE[PreferenceResolver::THEME_COOKIE], $_COOKIE[PreferenceResolver::LANGUAGE_COOKIE]);
        PreferenceResolver::clearThemeOverride();
        $user = new User();
        $user->name = 'Tester';
        Auth::$user = $user;
    }

    protected function tearDown(): void
    {
        unset($_COOKIE[PreferenceResolver::THEME_COOKIE], $_COOKIE[PreferenceResolver::LANGUAGE_COOKIE]);
        PreferenceResolver::clearThemeOverride();
        Auth::$user = null;

        foreach (array_diff($this->cacheFiles(), $this->cacheBefore) as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        parent::tearDown();
    }

    public function testCyberpunkMenuDoesNotLeakIntoDefaultOrOtherThemes(): void
    {
        $themes = array_keys(Functions::getThemes());
        self::assertContains('cyberpunk', $themes);

        $_COOKIE[PreferenceResolver::THEME_COOKIE] = 'cyberpunk';
        self::assertStringContainsString('cyber-rightbar', $this->renderUserMenu());

        foreach ([...$themes, ...array_reverse($themes), ...$themes] as $theme) {
            $_COOKIE[PreferenceResolver::THEME_COOKIE] = $theme;
            $html = $this->renderUserMenu();
            $dom = new \DOMDocument();
            @$dom->loadHTML($html);
            $xpath = new \DOMXPath($dom);
            self::assertSame($theme === 'cyberpunk' ? 1 : 0, $xpath->query(
                '//*[contains(concat(" ", normalize-space(@class), " "), " cyber-rightbar ")]'
            )->length);

            if ($theme === 'cyberpunk') {
                self::assertStringContainsString('cyber-rightbar', $html, 'Cyberpunk theme must keep its own menu');
            } else {
                self::assertStringNotContainsString('cyber-rightbar', $html, "Theme '$theme' inherited the cyberpunk menu");
            }
        }

        $_COOKIE[PreferenceResolver::THEME_COOKIE] = 'cyberpunk';
        self::assertStringContainsString('cyber-rightbar', $this->renderUserMenu());
    }

    public function testCompleteLayoutsKeepCssAndMenuConsistentAcrossWarmSwitches(): void
    {
        foreach (['cyberpunk', ...array_keys(Functions::getThemes()), 'cyberpunk', 'default'] as $theme) {
            $_COOKIE[PreferenceResolver::THEME_COOKIE] = $theme;
            $html = $this->render('partial.layout.main');
            $dom = new \DOMDocument();
            @$dom->loadHTML($html);
            $xpath = new \DOMXPath($dom);
            self::assertSame(1, $xpath->query('//html/body')->length);
            self::assertSame($theme === 'cyberpunk' ? 1 : 0, $xpath->query(
                '//*[contains(concat(" ", normalize-space(@class), " "), " cyber-rightbar ")]'
            )->length);
            self::assertStringContainsString('/themes/' . $theme . '/css/default.css', $html);
        }
    }

    public function testRealLoginFormAcrossAllThemesWithColdAndWarmCaches(): void
    {
        foreach (array_keys(Functions::getThemes()) as $theme) {
            $_COOKIE[PreferenceResolver::THEME_COOKIE] = $theme;
            for ($pass = 0; $pass < 2; $pass++) {
                $dom = new \DOMDocument();
                $html = $this->render('page.login');
                @$dom->loadHTML($html);
                $xpath = new \DOMXPath($dom);
                self::assertSame(1, $xpath->query('//form[translate(@method,"post","POST")="POST"]')->length);
                self::assertSame(1, $xpath->query('//form//input[@name="username"]')->length);
                self::assertSame(1, $xpath->query('//form//input[@name="password" and @type="password"]')->length);
                self::assertSame(1, $xpath->query('//form//button[@type="submit"]')->length);
                self::assertStringNotContainsString('::component.card', $html);
                if ($theme !== 'cyberpunk') {
                    self::assertStringNotContainsString('cyber-rightbar', $html);
                }
            }
        }
    }

    public function testHeadCssAndSwitcherUseTheSameEffectiveTheme(): void
    {
        $_COOKIE[PreferenceResolver::THEME_COOKIE] = 'cyberpunk';

        $head = $this->render('partial.head');
        self::assertStringContainsString('/themes/cyberpunk/css/default.css', $head);
        self::assertStringNotContainsString('/themes/default/css/default.css', $head);
        $this->assertSwitcherMarks('cyberpunk');

        $_COOKIE[PreferenceResolver::THEME_COOKIE] = 'default';

        $head = $this->render('partial.head');
        self::assertStringContainsString('/themes/default/css/default.css', $head);
        self::assertStringNotContainsString('/themes/cyberpunk/css/default.css', $head);
        $this->assertSwitcherMarks('default');
    }

    public function testInvalidThemeFallsBackToDefaultWithoutLeakingCyberpunk(): void
    {
        $_COOKIE[PreferenceResolver::THEME_COOKIE] = '../cyberpunk';

        $head = $this->render('partial.head');
        self::assertStringContainsString('/themes/default/css/default.css', $head);
        self::assertStringNotContainsString('/themes/cyberpunk/css/default.css', $head);
        self::assertStringNotContainsString('cyber-rightbar', $this->renderUserMenu());
    }

    public function testRequestScopedOverrideDrivesEveryThemeConsumer(): void
    {
        $_COOKIE[PreferenceResolver::THEME_COOKIE] = 'cyberpunk';
        PreferenceResolver::overrideThemeForRequest('default');

        self::assertSame('default', PreferenceResolver::theme());
        self::assertStringContainsString('/themes/default/css/default.css', $this->render('partial.head'));
        self::assertStringNotContainsString('cyber-rightbar', $this->renderUserMenu());
        $this->assertSwitcherMarks('default');

        PreferenceResolver::clearThemeOverride();
        self::assertSame('cyberpunk', PreferenceResolver::theme());
        self::assertStringContainsString('cyber-rightbar', $this->renderUserMenu());
    }

    public function testPageHeaderVisibilityAcrossThemes(): void
    {
        foreach (array_keys(Functions::getThemes()) as $theme) {
            $_COOKIE[PreferenceResolver::THEME_COOKIE] = $theme;
            foreach ([null, false, true] as $hide) {
                foreach (['Theme test', ''] as $title) {
                    $data = ['me' => $this->controllerStub($title), 'title' => $title];
                    if ($hide !== null) {
                        $data['hide_page_title'] = $hide;
                    }
                    $html = $this->render('partial.layout.main', $data);
                    $dom = new \DOMDocument();
                    @$dom->loadHTML($html);
                    $xpath = new \DOMXPath($dom);
                    $headings = $xpath->query('//h1');
                    $message = $theme . ': ' . var_export($hide, true) . ': ' . $title;
                    self::assertSame($hide === true || $title === '' ? 0 : ($theme === 'cyberpunk' ? 1 : 2), $headings->length, $message);
                    foreach ($headings as $heading) {
                        self::assertStringContainsString('THEME TEST', strtoupper($heading->textContent), $message);
                    }
                    if ($theme === 'cyberpunk') {
                        self::assertStringContainsString('cyber-sidebar-col', $html);
                        self::assertStringContainsString('cyber-actions', $html);
                    } else {
                        self::assertStringContainsString('global-actions-container', $html);
                    }
                }
            }
        }
    }

    private function renderUserMenu(): string
    {
        return $this->render('partial.user_menu');
    }

    private function render(string $view, array $data = []): string
    {
        $theme = PreferenceResolver::theme(Auth::$user);
        $paths = [];

        foreach (['APP_PATH', 'ALX_PATH'] as $constant) {
            $root = rtrim((string) constant($constant), '/');
            if ($theme !== 'default' && is_dir($root . '/templates/themes/' . $theme)) {
                $paths[] = $root . '/templates/themes/' . $theme;
            }
        }
        foreach (['APP_PATH', 'ALX_PATH'] as $constant) {
            $root = rtrim((string) constant($constant), '/');
            $paths[] = $root . '/Modules/Admin/Templates';
            $paths[] = $root . '/src/Modules/Admin/Templates';
        }
        foreach (['APP_PATH', 'ALX_PATH'] as $constant) {
            $paths[] = rtrim((string) constant($constant), '/') . '/templates';
        }

        $template = new Template($view);
        $template->setPaths($paths);

        return (string) $template->render(null, array_replace([
            'me' => $this->controllerStub(),
            'title' => 'Theme test',
            'main_menu' => [],
            'user_menu' => [],
        ], $data));
    }

    private function controllerStub(string $title = 'Theme test'): object
    {
        return new class($title) {
            public function __construct(public string $title) {}
            public ?string $backUrl = null;
            public array $alerts = [];

            public function getRenderFooter(): string
            {
                return '';
            }

            public function getRenderHeader(): string
            {
                return '';
            }

            public function _(string $key, array $replace = [], ?string $domain = null): string
            {
                return $key;
            }
        };
    }

    private function assertSwitcherMarks(string $theme): void
    {
        $html = $this->render('partial.theme_switcher');

        self::assertMatchesRegularExpression(
            '/class="dropdown-item[^"]*active[^"]*"\s+href="[^"]*theme=' . preg_quote($theme, '/') . '/',
            $html
        );
    }

    /** @return list<string> */
    private function cacheFiles(): array
    {
        $files = glob(constant('APP_PATH') . '/var/cache/blade/*/*/*') ?: [];
        sort($files);

        return $files;
    }
}
