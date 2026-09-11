<?php

namespace App\Console\Commands;

use App\Component\Catalog\ComponentCatalog;
use App\Component\Catalog\ComponentCatalogAuditor;
use Illuminate\Console\Command;

final class ComponentLintCommand extends Command
{
    protected $signature = 'component:lint {--json : Emit machine-readable JSON}';

    protected $description = 'Audit Component Catalog coverage, contracts, factories and co-located views';

    public function handle(ComponentCatalog $catalog, ComponentCatalogAuditor $auditor): int
    {
        $result = $auditor->audit($catalog);

        if ($this->option('json')) {
            $this->line((string) json_encode(
                $result,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            ));
        } else {
            foreach ($result['errors'] as $error) {
                $this->components->error($error);
            }
            foreach ($result['warnings'] as $warning) {
                $this->components->warn($warning);
            }

            $this->table(['Registered', 'Discovered', 'Errors', 'Warnings'], [[
                $result['stats']['registered'],
                $result['stats']['discovered'],
                $result['stats']['errors'],
                $result['stats']['warnings'],
            ]]);
        }

        return $result['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
