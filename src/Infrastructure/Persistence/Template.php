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

namespace Alxarafe\Infrastructure\Persistence;

use Alxarafe\Infrastructure\Auth\Auth;
use Alxarafe\Infrastructure\Auth\PreferenceResolver;
use Illuminate\View\Component;
use Jenssegers\Blade\Blade;

class Template
{
    protected ?string $templateName;
    protected array $paths = [];
    protected ?Blade $blade = null;
    private ?BladeContainer $container = null;

    /** @var list<self> */
    private static array $activeStack = [];

    public function __construct(?string $templateName = null)
    {
        $this->templateName = $templateName;
    }

    public function setPaths(array $paths): void
    {
        $this->paths = $paths;
        $this->blade = null;
    }

    public function addPath(string $path): void
    {
        if (!in_array($path, $this->paths)) {
            $this->paths[] = $path;
            $this->blade = null;
        }
    }

    public function setTemplateName(?string $name): void
    {
        $this->templateName = $name;
    }

    public function getTemplateName(): ?string
    {
        return $this->templateName;
    }

    public function render(?string $view = null, array $data = []): string|false
    {
        $view = $view ?? $this->templateName;
        if (!$view) {
            if (class_exists(\Modules\Admin\Controller\ErrorController::class)) {
                $url = \Modules\Admin\Controller\ErrorController::url() . '&message=' . urlencode(\Alxarafe\Infrastructure\Lib\Trans::_('template_no_view_specified'));
                \Alxarafe\Infrastructure\Lib\Functions::httpRedirect($url);
            }
            return "No view specified.";
        }

        $previousContainer = \Illuminate\Container\Container::getInstance();
        self::$activeStack[] = $this;
        try {
            // Initialize Blade if paths are set
            if ($this->blade === null && !empty($this->paths)) {
                // Theme-specific cache path to avoid cross-theme component spills
                $theme = PreferenceResolver::theme(Auth::$user);
            
                // Compiled components embed the selected override. Include the ordered
                // search context, even when two renderers use the same theme.
                $context = hash('sha256', serialize($this->paths));
                $cachePath = constant('APP_PATH') . '/var/cache/blade/' . $theme . '/' . $context;
                if (!is_dir($cachePath)) {
                    if (!mkdir($cachePath, 0775, true) && !is_dir($cachePath)) {
                        throw new \RuntimeException('Cannot create Blade cache: ' . $cachePath);
                    }
                }

                // Each Template owns its Blade services. Reusing a container keeps
                // the first FileViewFinder (and its view-name cache) alive, which
                // leaks theme overrides into later renders.
                $container = new \Alxarafe\Infrastructure\Persistence\BladeContainer();
                $this->container = $container;
                \Illuminate\Container\Container::setInstance($container);

                $this->blade = new Blade($this->paths, $cachePath, $container);

                // Ensure the view service is correctly registered for component resolution
                $factory = $container->make('view');
                $container->instance(\Illuminate\Contracts\View\Factory::class, $factory);
                $container->alias('view', \Illuminate\Contracts\View\Factory::class);

                // Ensure paths are added to the FileViewFinder ACTUAL instance used by the factory
                $finder = $factory->getFinder();
                foreach ($this->paths as $path) {
                    $finder->addLocation($path);
                }

                // Bind a mock Application to satisfy Blade's ComponentTagCompiler (requires getNamespace())
                if (!$container->bound(\Illuminate\Contracts\Foundation\Application::class)) {
                    $container->singleton(\Illuminate\Contracts\Foundation\Application::class, function () {
                        return new class {
                            public function getNamespace()
                            {
                                return 'Alxarafe\\';
                            }
                        };
                    });
                }

                // Register only roots that actually provide anonymous components.
                // Blade creates the hash namespace itself and searches these paths in
                // registration order, which preserves the public template precedence.
                foreach ($this->paths as $path) {
                    $cleanPath = rtrim($path, '/');
                    if (is_dir($cleanPath . '/component')) {
                        $this->blade->compiler()->anonymousComponentPath($cleanPath);
                        $this->blade->compiler()->anonymousComponentPath($cleanPath . '/component', '');
                    }
                }

                // Illuminate caches the component factory and resolved anonymous
                // views statically. A new Blade factory must not reuse either cache.
                Component::forgetFactory();
                Component::flushCache();

                // Template Tracer Hook
                if (class_exists(\Alxarafe\Infrastructure\Tools\Debug::class)) {
                    $this->blade->composer('*', function ($view) {
                        \Alxarafe\Infrastructure\Tools\Debug::addTemplateTrace($view->getName(), $view->getPath());
                    });
                }

                // Register native custom directive for resource-controller components
                $this->blade->directive('renderComponent', function ($expression) {
                    error_log("Blade directive renderComponent called with expression: " . $expression);
                    return "<?php echo \Alxarafe\Infrastructure\Component\ComponentRenderer::render($expression); ?>";
                });
            }

            $viewName = str_replace('/', '.', $view);

            if ($this->container !== null) {
                \Illuminate\Container\Container::setInstance($this->container);
                Component::forgetFactory();
                Component::flushCache();
            }
            if ($this->blade) {
                $exists = $this->blade->exists($viewName);
                // Using Blade to render
                if ($exists) {
                    return $this->blade->make($viewName, $data)->render();
                }
            }

            // Fallback for simple view searching (or if Blade fails/not configured)
            extract($data);
            ob_start();

            // Search in provided paths first
            foreach ($this->paths as $path) {
                $file = $path . '/' . $view . '.php';
                if (file_exists($file)) {
                    include $file;
                    return ob_get_clean();
                }
            }

            ob_end_clean();

            // Simple fallback message if Blade fails
            if ($this->blade && !$this->blade->exists($viewName)) {
                return "View not found: $view. Searched in: " . implode(', ', $this->paths);
            }

            return "View not found (Legacy): $view";
        } finally {
            array_pop(self::$activeStack);
            \Illuminate\Container\Container::setInstance($previousContainer);
            Component::forgetFactory();
            Component::flushCache();
        }
    }

    public static function current(): ?self
    {
        return self::$activeStack === [] ? null : self::$activeStack[array_key_last(self::$activeStack)];
    }
}
