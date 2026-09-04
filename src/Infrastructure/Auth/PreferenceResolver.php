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

    public static function theme(?User $user = null): string
    {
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

    public static function clearPersonalCookies(): void
    {
        self::expireCookie(self::THEME_COOKIE);
        self::expireCookie(self::LANGUAGE_COOKIE);
    }

    public static function synchronizeForUser(?User $user): void
    {
        self::writeCookie(self::THEME_COOKIE, self::theme($user));
        self::writeCookie(self::LANGUAGE_COOKIE, self::language($user));
    }

    private static function resolve(
        string $cookie,
        mixed $user,
        mixed $global,
        string $fallback,
        array $available
    ): string {
        foreach ([$_COOKIE[$cookie] ?? null, $user, $global, $fallback] as $candidate) {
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
        self::writeCookie($cookie, $value);
        return true;
    }

    private static function global(string $name): mixed
    {
        try {
            return Config::getConfig()->main->{$name} ?? null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function writeCookie(string $name, string $value): void
    {
        $_COOKIE[$name] = $value;
        setcookie($name, $value, self::cookieOptions(time() + self::COOKIE_LIFETIME));
    }

    private static function expireCookie(string $name): void
    {
        unset($_COOKIE[$name]);
        setcookie($name, '', self::cookieOptions(time() - 3600));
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
