<?php

/*
 * Copyright (C) 2024-2026 Rafael San José <rsanjose@alxarafe.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace Alxarafe\Infrastructure\Auth;

use Alxarafe\Infrastructure\Persistence\Config;
use Alxarafe\Infrastructure\Lib\Messages;
use Alxarafe\Infrastructure\Lib\Trans;
use Modules\Admin\Controller\ConfigController;
use Modules\Admin\Model\User;
use DebugBar\DebugBarException;
use Random\RandomException;

abstract class Auth
{
    private const COOKIE_NAME = 'alxarafe_login';
    private const COOKIE_USER = self::COOKIE_NAME . '_user';
    private const COOKIE_EXPIRE_TIME = 30 * 24 * 60 * 60; // 30 days

    public static ?User $user = null;
    /**
     * Contains the JWT security key
     *
     * @var string|null
     */
    private static ?string $security_key = null;

    public static function isLogged(): bool
    {
        self::$user = null;

        $hasAuthenticationCookies = isset($_COOKIE[self::COOKIE_USER]) || isset($_COOKIE[self::COOKIE_NAME]);
        if (!$hasAuthenticationCookies && defined('ALX_TESTING') && defined('ALX_TEST_USER')) {
            if (!empty(ALX_TEST_USER)) {
                // Mock user object
                self::$user = new User();
                self::$user->id = 1;
                self::$user->name = 'Tester';
                return true;
            }
        }

        $userId = $_COOKIE[self::COOKIE_USER] ?? null;
        $token = $_COOKIE[self::COOKIE_NAME] ?? null;

        if (empty($token) || empty($userId)) {
            return false;
        }

        try {
            /** @var User|null $candidate */
            $candidate = User::find($userId);
        } catch (\Throwable $e) {
            return false;
        }

        if (!$candidate || !is_string($candidate->token) || !hash_equals($candidate->token, (string)$token)) {
            return false;
        }

        self::$user = $candidate;
        return true;
    }

    /**
     * Return true if login is correct with user/mail and password.
     * TODO: This is a test. It will be checked against a user database.
     *
     * @param string $username
     * @param string $password
     *
     * @return bool
     */
    public static function login(string $username, string $password): bool
    {
        try {
            $user = User::where('name', $username)->first();
        } catch (\Exception $e) {
            Messages::addError(Trans::_('error_message', ['message' => $e->getMessage()]));
            return false;
        }

        if (!isset($user)) {
            return false;
        }

        if (!password_verify($password, $user->password)) {
            return false;
        }

        self::setLoginCookie($user->id);

        return true;
    }

    public static function setLoginCookie($userId): void
    {
        /** @var User|null $user */
        $user = User::find($userId);
        self::$user = $user;

        // Anonymous preferences must not override the authenticated user's
        // persisted preferences during or after login.
        PreferenceResolver::clearPersonalCookies();

        $token = self::generateToken();

        if (isset(self::$user)) {
            self::$user->saveToken($token);
        }

        // Cookie options for maximum compatibility (Lax instead of Strict prevents loss on some redirects)
        $cookie_options = [
            'expires' => time() + self::COOKIE_EXPIRE_TIME,
            'path' => '/',
            'secure' => false, // Set to true if HTTPS is enabled
            'httponly' => true,
            'samesite' => 'Lax',
        ];

        setcookie(self::COOKIE_USER, (string)$userId, $cookie_options);
        setcookie(self::COOKIE_NAME, $token, $cookie_options);

        PreferenceResolver::synchronizeForUser(self::$user);
    }

    private static function generateToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function logout(): void
    {
        $cookie_options = [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => false,
            'httponly' => true,
            'samesite' => 'Lax',
        ];
        // Erase old cookies using the same options as creation
        setcookie(self::COOKIE_USER, '', $cookie_options);
        setcookie(self::COOKIE_NAME, '', $cookie_options);
        self::$user = null;
        PreferenceResolver::clearPersonalCookies();
    }

    /**
     * Return the JWT security Key
     *
     * @return string|null
     * @throws DebugBarException
     * @throws RandomException
     */
    public static function getSecurityKey()
    {
        if (self::$security_key !== null) {
            return self::$security_key;
        }

        $config = Config::getConfig();
        if (!isset($config->security->jwt_secret_key)) {
            $config->security->jwt_secret_key = bin2hex(random_bytes(20));
            if (!Config::setConfig($config)) {
                return null;
            }
        }

        self::$security_key = $config->security->jwt_secret_key;
        return self::$security_key;
    }
}
