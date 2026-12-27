<?php

/*
 * Copyright (C) 2024-2026 Rafael San José <rsanjose@alxarafe.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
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

declare(strict_types=1);

namespace Alxarafe\Infrastructure\Persistence;

use Illuminate\Container\Container;
use Illuminate\Contracts\Container\Container as ContainerInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Facade;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\Factory;
use Illuminate\View\ViewServiceProvider;

/**
 * Standalone Illuminate view environment for Blade rendering.
 */
class Blade
{
    protected ContainerInterface $container;
    private Factory $factory;
    private BladeCompiler $compiler;

    public function __construct(array $viewPaths, string $cachePath, ?ContainerInterface $container = null)
    {
        $this->container = $container ?: new BladeContainer();

        $this->container->bindIf('files', fn () => new Filesystem());
        $this->container->bindIf('events', fn () => new Dispatcher());
        $this->container->bindIf('config', fn () => /** @psalm-suppress MissingTemplateParam */ new class ([
            'view' => [
                'paths' => $viewPaths,
                'compiled' => $cachePath,
            ],
        ]) implements \ArrayAccess {
            public function __construct(private array $items)
            {
            }

            public function get(string $key, mixed $default = null): mixed
            {
                $value = $this->items;
                foreach (explode('.', $key) as $segment) {
                    if (!is_array($value) || !array_key_exists($segment, $value)) {
                        return $default;
                    }
                    $value = $value[$segment];
                }

                return $value;
            }

            public function offsetExists(mixed $offset): bool
            {
                return $this->get((string) $offset) !== null;
            }

            public function offsetGet(mixed $offset): mixed
            {
                return $this->get((string) $offset);
            }

            public function offsetSet(mixed $offset, mixed $value): void
            {
                $this->items[(string) $offset] = $value;
            }

            public function offsetUnset(mixed $offset): void
            {
                unset($this->items[(string) $offset]);
            }
        });

        /** @var \Illuminate\Contracts\Foundation\Application $app */
        $app = $this->container;
        Container::setInstance($this->container);
        Facade::setFacadeApplication($app);
        (new ViewServiceProvider($app))->register();

        $this->factory = $this->container->make('view');
        $this->compiler = $this->container->make('blade.compiler');
    }

    public function render(string $view, array $data = [], array $mergeData = []): string
    {
        return $this->make($view, $data, $mergeData)->render();
    }

    public function make(string $view, array $data = [], array $mergeData = []): View
    {
        return $this->factory->make($view, $data, $mergeData);
    }

    public function compiler(): BladeCompiler
    {
        return $this->compiler;
    }

    public function directive(string $name, callable $handler): void
    {
        $this->compiler->directive($name, $handler);
    }

    public function exists(string $view): bool
    {
        return $this->factory->exists($view);
    }

    public function composer(string|array $views, callable $callback): array
    {
        return $this->factory->composer($views, $callback);
    }

    public function __call(string $method, array $params): mixed
    {
        return $this->factory->{$method}(...$params);
    }
}
