<?php

namespace Alxarafe\Infrastructure\Component;

use Alxarafe\ResourceController\Component\AbstractField;
use Alxarafe\ResourceController\Component\Container\AbstractContainer;
use Alxarafe\Infrastructure\Auth\Auth;
use Alxarafe\Infrastructure\Auth\PreferenceResolver;
use Alxarafe\Infrastructure\Persistence\Template;

class ComponentRenderer
{
    public static function render(object $component, array $extraData = []): string
    {
        $renderer = Template::current() ?? self::createRenderer();

        $viewName = '';
        $data = [];

        if ($component instanceof AbstractField) {
            $componentName = $component->getComponent();
            if ($componentName === 'text') {
                $componentName = 'input';
            } elseif ($componentName === 'select2') {
                $componentName = 'select';
            }
            $viewName = 'component/form/' . $componentName;
            $data = $component->jsonSerialize();
        } elseif ($component instanceof AbstractContainer) {
            $viewName = 'component/container/' . $component->getContainerType();
            $data = $component->jsonSerialize();
            // Container views often expect the object itself as $container
            $data['container'] = $component;
        }

        if (!$viewName) {
            return '';
        }

        $data = array_merge($data, $extraData);
        if (!isset($data['attributes']) && class_exists(\Illuminate\View\ComponentAttributeBag::class)) {
            $data['attributes'] = new \Illuminate\View\ComponentAttributeBag($data['options'] ?? []);
        }

        if ($component instanceof AbstractField && isset($data['record'])) {
            if (($data['value'] ?? null) === null) {
                $data['value'] = self::extractValue((string)($data['field'] ?? ''), $data['record']);
            }
        }

        return (string) $renderer->render($viewName, $data);
    }

    private static function createRenderer(): Template
    {
        $renderer = new Template();
        $theme = PreferenceResolver::theme(Auth::$user);

        $roots = [];
        foreach (['APP_PATH', 'ALX_PATH'] as $constant) {
            if (defined($constant)) {
                $roots[] = rtrim((string) constant($constant), '/');
            }
        }

        foreach ($roots as $root) {
            $themePath = $root . '/templates/themes/' . $theme;
            if ($theme !== 'default' && is_dir($themePath)) {
                $renderer->addPath($themePath);
            }
        }

        foreach ($roots as $root) {
            if (is_dir($root . '/templates')) {
                $renderer->addPath($root . '/templates');
            }
        }

        return $renderer;
    }

    private static function extractValue(string $field, mixed $record): mixed
    {
        $value = $record;
        foreach (explode('.', $field) as $key) {
            if (is_object($value) && isset($value->$key)) {
                $value = $value->$key;
            } elseif (is_array($value) && array_key_exists($key, $value)) {
                $value = $value[$key];
            } else {
                return null;
            }
        }
        return $value;
    }
}
