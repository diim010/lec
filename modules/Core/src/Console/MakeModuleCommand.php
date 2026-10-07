<?php

declare(strict_types=1);

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

/**
 * Scaffolds a new module with the standard DDD layout and registers its
 * namespaces in composer.json. Use for customer-specific modules (ClientAcme...).
 */
final class MakeModuleCommand extends Command
{
    protected $signature = 'make:module {name : StudlyCase module name} {--depends=Core : Comma-separated dependencies}';

    protected $description = 'Create a new domain module skeleton';

    private const DIRECTORIES = [
        'src/Domain/Models', 'src/Domain/Enums', 'src/Domain/Events', 'src/Domain/Contracts', 'src/Domain/ValueObjects',
        'src/Application/Actions', 'src/Application/Data', 'src/Application/Listeners',
        'src/Infrastructure', 'src/Http/Api/V1/Controllers', 'src/Http/Api/V1/Resources', 'src/Http/Api/V1/Requests',
        'src/Filament/Resources', 'src/Filament/Clusters', 'src/Filament/Pages', 'src/Filament/Widgets',
        'src/Providers', 'database/migrations', 'database/factories', 'database/seeders',
        'routes', 'lang/ru', 'lang/en', 'tests/Unit', 'tests/Feature',
    ];

    public function handle(Filesystem $files): int
    {
        $name = Str::studly((string) $this->argument('name'));
        $base = base_path("modules/{$name}");

        if ($files->exists($base)) {
            $this->error("Module [{$name}] already exists.");

            return self::FAILURE;
        }

        foreach (self::DIRECTORIES as $dir) {
            $files->ensureDirectoryExists("{$base}/{$dir}");
            $files->put("{$base}/{$dir}/.gitkeep", '');
        }

        $depends = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('depends')))));

        $files->put("{$base}/module.json", json_encode([
            'name' => $name,
            'description' => '',
            'version' => '0.1.0',
            'provider' => "Modules\\{$name}\\Providers\\{$name}ServiceProvider",
            'depends_on' => $depends,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

        $files->put("{$base}/src/Providers/{$name}ServiceProvider.php", <<<PHP
            <?php

            declare(strict_types=1);

            namespace Modules\\{$name}\\Providers;

            use Modules\\Core\\Modules\\ModuleServiceProvider;

            final class {$name}ServiceProvider extends ModuleServiceProvider
            {
                public function moduleName(): string
                {
                    return '{$name}';
                }

                public function permissions(): array
                {
                    return [];
                }
            }

            PHP);

        $files->put("{$base}/routes/api.php", "<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n\n// Route::prefix('admin')->middleware('auth:sanctum')->group(function (): void {});\n");

        $this->registerAutoload($files, $name);

        $this->info("Module [{$name}] created. Run `composer dump-autoload`.");

        return self::SUCCESS;
    }

    private function registerAutoload(Filesystem $files, string $name): void
    {
        $path = base_path('composer.json');
        $composer = json_decode($files->get($path), true, flags: JSON_THROW_ON_ERROR);

        $composer['autoload']['psr-4']["Modules\\{$name}\\"] = "modules/{$name}/src/";
        $composer['autoload']['psr-4']["Modules\\{$name}\\Database\\"] = "modules/{$name}/database/";
        $composer['autoload-dev']['psr-4']["Modules\\{$name}\\Tests\\"] = "modules/{$name}/tests/";

        $files->put($path, json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }
}
