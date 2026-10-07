<?php

declare(strict_types=1);

namespace Modules\Core\Modules;

use InvalidArgumentException;

/**
 * Immutable description of a module, read from modules/<Name>/module.json.
 */
final readonly class ModuleManifest
{
    /**
     * @param  list<string>  $dependsOn
     */
    public function __construct(
        public string $name,
        public string $path,
        public string $namespace,
        public string $provider,
        public string $version,
        public string $description,
        public array $dependsOn,
        public bool $core,
        public int $navigationSort,
    ) {}

    public static function fromFile(string $file): self
    {
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

        if (! is_array($data) || ! isset($data['name'], $data['provider'])) {
            throw new InvalidArgumentException("Invalid module manifest [{$file}].");
        }

        return new self(
            name: (string) $data['name'],
            path: dirname($file),
            namespace: (string) ($data['namespace'] ?? 'Modules\\'.$data['name']),
            provider: (string) $data['provider'],
            version: (string) ($data['version'] ?? '0.1.0'),
            description: (string) ($data['description'] ?? ''),
            dependsOn: array_values(array_map('strval', $data['depends_on'] ?? [])),
            core: (bool) ($data['core'] ?? false),
            navigationSort: (int) ($data['navigation_sort'] ?? 100),
        );
    }

    public function path(string $relative = ''): string
    {
        return $relative === '' ? $this->path : $this->path.DIRECTORY_SEPARATOR.ltrim($relative, DIRECTORY_SEPARATOR);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'version' => $this->version,
            'description' => $this->description,
            'depends_on' => $this->dependsOn,
            'core' => $this->core,
        ];
    }
}
