<?php

namespace App\Domain\Notifications\Templates;

use Illuminate\Contracts\Translation\Loader;

/**
 * The translation loader, with HQ's wording laid over the notifications lines.
 */
final class TemplateLoader implements Loader
{
    public function __construct(private readonly Loader $files) {}

    /** @return array<mixed> */
    public function load($locale, $group, $namespace = null)
    {
        $lines = $this->files->load($locale, $group, $namespace);
        if ($group !== 'notifications' || ($namespace !== null && $namespace !== '*')) {
            return $lines;
        }

        foreach (TemplateOverrides::lines($locale) as $key => $text) {
            data_set($lines, $key, $text);
        }

        return $lines;
    }

    public function addNamespace($namespace, $hint)
    {
        $this->files->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path)
    {
        $this->files->addJsonPath($path);
    }

    /** @return array<string, string> */
    public function namespaces()
    {
        return $this->files->namespaces();
    }
}
