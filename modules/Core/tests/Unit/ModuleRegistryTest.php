<?php

use Modules\Core\Modules\Exceptions\ModuleDependencyException;
use Modules\Core\Modules\ModuleRegistry;

function moduleFixture(array $modules): string
{
    $dir = sys_get_temp_dir().'/lec-modules-'.uniqid();
    foreach ($modules as $name => $spec) {
        mkdir("{$dir}/{$name}", recursive: true);
        file_put_contents("{$dir}/{$name}/module.json", json_encode([
            'name' => $name,
            'provider' => "Modules\\{$name}\\Provider",
            'depends_on' => $spec['deps'] ?? [],
            'core' => $spec['core'] ?? false,
        ]));
    }

    return $dir;
}

it('orders enabled modules so dependencies boot first', function () {
    $dir = moduleFixture([
        'Sales' => ['deps' => ['Catalog', 'Customer']],
        'Catalog' => ['deps' => ['Core']],
        'Customer' => ['deps' => ['Core']],
        'Core' => ['core' => true],
    ]);

    $order = array_keys((new ModuleRegistry($dir))->enabled());

    expect($order[0])->toBe('Core')
        ->and(array_search('Sales', $order))->toBeGreaterThan(array_search('Catalog', $order))
        ->and(array_search('Sales', $order))->toBeGreaterThan(array_search('Customer', $order));
});

it('pulls in transitive dependencies and core modules for a partial selection', function () {
    $dir = moduleFixture([
        'Core' => ['core' => true],
        'Identity' => ['core' => true, 'deps' => ['Core']],
        'Catalog' => ['deps' => ['Core']],
        'Sales' => ['deps' => ['Catalog']],
        'Marketing' => ['deps' => ['Sales']],
    ]);

    $enabled = array_keys((new ModuleRegistry($dir, ['Sales']))->enabled());

    expect($enabled)->toContain('Core', 'Identity', 'Catalog', 'Sales')->not->toContain('Marketing');
});

it('rejects circular dependencies', function () {
    $dir = moduleFixture(['A' => ['deps' => ['B']], 'B' => ['deps' => ['A']]]);

    (new ModuleRegistry($dir))->enabled();
})->throws(ModuleDependencyException::class, 'Circular');

it('rejects a missing dependency', function () {
    (new ModuleRegistry(moduleFixture(['A' => ['deps' => ['Ghost']]])))->enabled();
})->throws(ModuleDependencyException::class, 'Ghost');

it('refuses to disable a module that others depend on', function () {
    $dir = moduleFixture(['Core' => [], 'Catalog' => ['deps' => ['Core']]]);

    (new ModuleRegistry($dir, '*', ['Core']))->enabled();
})->throws(ModuleDependencyException::class, 'explicitly disabled');
