<?php

declare(strict_types=1);

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Modules\Core\Modules\ModuleManifest;
use Modules\Core\Modules\ModuleRegistry;

final class ModuleListCommand extends Command
{
    protected $signature = 'module:list {--json : Output as JSON}';

    protected $description = 'List modules, their dependencies and whether they are enabled';

    public function handle(ModuleRegistry $registry): int
    {
        $enabled = array_keys($registry->enabled());

        $rows = array_map(fn (ModuleManifest $m): array => [
            'name' => $m->name,
            'version' => $m->version,
            'enabled' => in_array($m->name, $enabled, true),
            'boot_order' => ($i = array_search($m->name, $enabled, true)) === false ? null : $i + 1,
            'depends_on' => $m->dependsOn,
        ], array_values($registry->all()));

        usort($rows, fn (array $a, array $b): int => ($a['boot_order'] ?? PHP_INT_MAX) <=> ($b['boot_order'] ?? PHP_INT_MAX));

        if ($this->option('json')) {
            $this->line((string) json_encode($rows, JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->table(['#', 'Module', 'Version', 'Enabled', 'Depends on'], array_map(fn (array $r): array => [
            $r['boot_order'] ?? '-',
            $r['name'],
            $r['version'],
            $r['enabled'] ? '<info>yes</info>' : '<comment>no</comment>',
            implode(', ', $r['depends_on']),
        ], $rows));

        return self::SUCCESS;
    }
}
