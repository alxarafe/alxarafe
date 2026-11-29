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

namespace Alxarafe\Infrastructure\Lib;

use Alxarafe\Infrastructure\Testing\HttpResponseException;
use Alxarafe\Infrastructure\Tools\Debug;

abstract class Functions
{
    /**
     * Obtains the main url
     *
     * @return string
     */
    public static function getUrl()
    {
        $ssl = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on') ||
               (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https');
        $proto = strtolower($_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1');
        $proto = substr($proto, 0, strpos($proto, '/')) . ($ssl ? 's' : '');
        if (isset($_SERVER['HTTP_HOST'])) {
            $host = $_SERVER['HTTP_HOST'];
        } else {
            $port = $_SERVER['SERVER_PORT'];
            $port = ((!$ssl && $port == '80') || ($ssl && $port == '443')) ? '' : ':' . $port;
            $host = $_SERVER['SERVER_NAME'] . $port;
        }

        $script = $_SERVER['SCRIPT_NAME'];

        $script = substr($script, 0, strlen($script) - strlen('/index.php'));
        return $proto . '://' . $host . $script;
    }

    /**
     * This function is used to obtain the value of a POST variable, and if it does not exist
     * (for example, the first time the form is loaded), take a default value.
     *
     * @param $postVar
     * @param $defaultValue
     * @return mixed
     */
    public static function getIfIsset($postVar, $defaultValue)
    {
        $return = filter_input(INPUT_POST, $postVar);
        return ($return === null || $return === false) ? $defaultValue : $return;
    }

    /**
     * Defines the constant $name, if it is not already defined.
     *
     * @param string $name
     * @param        $value
     */
    public static function defineIfNotDefined(string $name, $value)
    {
        if (!defined($name)) {
            define($name, $value);
        }
    }

    /**
     * Convert an array of attributes to a string.
     *
     * @param array $attributes
     * @return string
     */
    public static function htmlAttributes(array $attributes): string
    {
        $_attributes = '';
        foreach ($attributes as $key => $value) {
            $_attributes .= $key . '="' . htmlspecialchars($value ?? '') . '" ';
        }
        return trim($_attributes);
    }

    public static function getThemes()
    {
        $themes = ['default' => 'Default (System)'];
        $paths = [];

        if (defined('ALX_PATH')) {
            $routes = [
                '/templates/themes',
                '/src/templates/themes',
                '/vendor/alxarafe/alxarafe/templates/themes',
            ];
            foreach ($routes as $route) {
                $paths[] = constant('ALX_PATH') . $route;
            }
        }

        if (defined('APP_PATH')) {
            $paths[] = constant('APP_PATH') . '/templates/themes';
        }

        foreach ($paths as $candidate) {
            $path = realpath($candidate);
            if ($path === false || !is_dir($path)) {
                continue;
            }

            foreach (glob($path . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
                $name = basename($dir);
                if ($name !== 'default') {
                    $themes[$name] = ucfirst($name);
                }
            }
        }

        return $themes;
    }

    /**
     * Gets the list of files that match a pattern, at the first path in the array
     * where the matching files exist.
     *
     * @param $pathArray
     * @param $pattern
     * @return string[]
     */
    public static function getFirstNonEmptyDirectory($pathArray, $pattern): array
    {
        foreach ($pathArray as $path) {
            $realPath = realpath(constant('BASE_PATH') . '/..' . $path);
            if ($realPath === false || !is_dir($realPath)) {
                continue;
            }
            $files = glob($realPath . '/*' . $pattern);
            if (!empty($files)) {
                $result = [];
                foreach ($files as $file) {
                    $result[$file] = basename($file, $pattern);
                }
                return $result;
            }
        }
        return [];
    }

    public static function httpRedirect(string $url)
    {
        if (defined('ALX_TESTING')) {
            throw new \Alxarafe\Infrastructure\Testing\HttpResponseException(['redirect' => $url], "Redirect to $url");
        }
        // Temporary logging to debug redirect loops
        error_log("[ALX-DEBUG] Redirecting to: " . $url . " | From: " . ($_SERVER['REQUEST_URI'] ?? 'Unknown'));
        header('Location: ' . $url);
        die();
    }

    public static function exec(string $command): void
    {
        $output = [];
        $return_var = 0;
        exec($command, $output, $return_var);
        if ($return_var !== 0) {
            throw new \Exception(Trans::_('command_failed_output', ['command' => $command, 'output' => implode("\n", $output)]));
        }
        \Alxarafe\Infrastructure\Tools\Debug::message("Command executed: $command. Output: " . implode("\n", $output));
    }

    /**
     * Recursively removes a directory or its contents.
     *
     * @param string $dir
     * @param bool $removeRoot
     * @return int Number of files/directories removed
     */
    public static function recursiveRemove(string $dir, bool $removeRoot = false): int
    {
        $count = 0;
        if (!is_dir($dir)) {
            if (file_exists($dir)) {
                if (unlink($dir)) {
                    $count++;
                }
            }
            return $count;
        }

        $objects = scandir($dir);
        if ($objects === false) {
            \Alxarafe\Infrastructure\Tools\Debug::message("Failed to scandir: $dir");
            return 0;
        }

        foreach ($objects as $object) {
            if ($object !== "." && $object !== "..") {
                $path = $dir . DIRECTORY_SEPARATOR . $object;
                if (is_dir($path) && !is_link($path)) {
                    $count += self::recursiveRemove($path, true);
                } else {
                    if (unlink($path)) {
                        $count++;
                    } else {
                        \Alxarafe\Infrastructure\Tools\Debug::message("Failed to unlink: $path");
                    }
                }
            }
        }

        if ($removeRoot) {
            if (rmdir($dir)) {
                $count++;
            } else {
                \Alxarafe\Infrastructure\Tools\Debug::message("Failed to rmdir: $dir");
            }
        }

        return $count;
    }
}
