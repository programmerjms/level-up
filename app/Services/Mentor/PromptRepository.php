<?php

namespace App\Services\Mentor;

use InvalidArgumentException;

/**
 * Loads versioned prompts from resources/prompts/{name}/{version}.md.
 * The version in use for each prompt is set in config/mentor.php.
 */
class PromptRepository
{
    public function __construct(private readonly ?string $basePath = null) {}

    public function get(string $name): Prompt
    {
        $version = config("mentor.prompts.{$name}");

        if (! is_string($version) || $version === '') {
            throw new InvalidArgumentException("No version configured for prompt [{$name}] in config/mentor.php");
        }

        if (! preg_match('/^[a-z0-9_]+$/', $name) || ! preg_match('/^v\d+$/', $version)) {
            throw new InvalidArgumentException("Invalid prompt name or version [{$name}/{$version}]");
        }

        $path = ($this->basePath ?? resource_path('prompts'))."/{$name}/{$version}.md";

        if (! is_file($path)) {
            throw new InvalidArgumentException("Prompt file not found: {$path}");
        }

        return new Prompt($name, $version, trim(file_get_contents($path)));
    }
}
