<?php

namespace Alxarafe\Infrastructure\Auth;

use Alxarafe\Infrastructure\Lib\Functions;
use Alxarafe\Infrastructure\Lib\Trans;
use Alxarafe\Infrastructure\Persistence\Config;
use Modules\Admin\Model\User;

final class PreferenceResolver
{
    public const THEME_COOKIE = 'alx_theme';
    public const LANGUAGE_COOKIE = 'alx_lang';
    private const COOKIE_LIFETIME = 2592000;
    private static ?string $themeOverride = null;

    public static function theme(?User $user = null): string
    {
        if (self::$themeOverride !== null) {
            return self::$themeOverride;
        }

        return self::resolve(
            self::THEME_COOKIE,
            $user?->theme,
            self::global('theme'),
            'default',
            array_keys(Functions::getThemes())
        );
    }

    public static function language(?User $user = null): string
    {
        return self::resolve(
            self::LANGUAGE_COOKIE,
            $user?->language,
            self::global('language'),
            Trans::FALLBACK_LANG,
            array_keys(Trans::getAvailableLanguagesWithFlags())
        );
    }

    public static function overrideThemeForRequest(string $theme): void
    {
        self::$themeOverride = in_array($theme, array_keys(Functions::getThemes()), true) ? $theme : 'default';
    }

    public static function clearThemeOverride(): void
    {
        self::$themeOverride = null;
    }

    public static function setTheme(string $value, ?User $user = null): bool
    {
        return self::set(self::THEME_COOKIE, 'theme', $value, array_keys(Functions::getThemes()), $user);
    }

    public static function setLanguage(string $value, ?User $user = null): bool
    {
        return self::set(
            self::LANGUAGE_COOKIE,
            'language',
            $value,
            array_keys(Trans::getAvailableLanguagesWithFlags()),
            $user
        );
    }

    public static function clearPersonalCookies(): bool
    {
        $themeCleared = self::expireCookie(self::THEME_COOKIE);
        $languageCleared = self::expireCookie(self::LANGUAGE_COOKIE);
        return $themeCleared && $languageCleared;
    }

    public static function synchronizeForUser(?User $user): bool
    {
        $themeWritten = self::writeCookie(self::THEME_COOKIE, self::theme($user));
        $languageWritten = self::writeCookie(self::LANGUAGE_COOKIE, self::language($user));
        return $themeWritten && $languageWritten;
    }

    private static function resolve(
        string $cookie,
        mixed $user,
        mixed $global,
        string $fallback,
        array $available
    ): string {
        $cookieValue = $_COOKIE[$cookie] ?? null;
        if ($cookieValue !== null && (!is_string($cookieValue) || !in_array($cookieValue, $available, true))) {
            self::expireCookie($cookie);
            $cookieValue = null;
        }

        foreach ([$cookieValue, $user, $global, $fallback] as $candidate) {
            if (is_string($candidate) && in_array($candidate, $available, true)) {
                return $candidate;
            }
        }
        return $fallback;
    }

    private static function set(string $cookie, string $attribute, string $value, array $available, ?User $user): bool
    {
        if (!in_array($value, $available, true)) {
            return false;
        }
        if ($user !== null) {
            $user->{$attribute} = $value;
            if (!$user->save()) {
                return false;
            }
        }
        return self::writeCookie($cookie, $value);
    }

    private static function global(string $name): mixed
    {
        if ($name === 'theme' && defined('THEME_SKIN')) {
            return constant('THEME_SKIN');
        }

        try {
            return Config::getConfig()->main->{$name} ?? null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function writeCookie(string $name, string $value): bool
    {
        if (headers_sent() || !setcookie($name, $value, self::cookieOptions(time() + self::COOKIE_LIFETIME))) {
            return false;
        }

        $_COOKIE[$name] = $value;
        return true;
    }

    private static function expireCookie(string $name): bool
    {
        if (headers_sent() || !setcookie($name, '', self::cookieOptions(time() - 3600))) {
            return false;
        }

        unset($_COOKIE[$name]);
        return true;
    }

    private static function cookieOptions(int $expires): array
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        return [
            'expires' => $expires,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }
}
