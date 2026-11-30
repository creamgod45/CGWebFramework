<?php

namespace Cg\ComponentFramework\Console\Commands;

use Cg\ComponentFramework\Component\Catalog\ComponentCatalog;
use Cg\ComponentFramework\Component\Catalog\ComponentCategory;
use Cg\ComponentFramework\Component\Catalog\ComponentDefinition;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class ComponentListCommand extends Command
{
    protected $signature = 'component:list
                            {--category= : Filter by catalog category}
                            {--search= : Search id, label, class, description or tags}
                            {--json : Emit machine-readable JSON}';

    protected $description = 'List the explicitly registered CG framework components';

    public function handle(ComponentCatalog $catalog): int
    {
        try {
            $category = $this->option('category');
            $resolvedCategory = is_string($category) && $category !== ''
                ? ComponentCategory::resolve($category)
                : null;
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $search = $this->option('search');
        $definitions = is_string($search) && trim($search) !== ''
            ? $catalog->search($search)
            : $catalog->all();

        if ($resolvedCategory !== null) {
            $definitions = array_values(array_filter(
                $definitions,
                static fn (ComponentDefinition $definition): bool => $definition->category() === $resolvedCategory,
            ));
        }

        if ($this->option('json')) {
            $this->line((string) json_encode(
                array_map(
                    static fn (ComponentDefinition $definition): array => $definition->toArray(),
                    $definitions,
                ),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            ));

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Label', 'Category', 'Contracts', 'Package', 'Since'],
            array_map(static fn (ComponentDefinition $definition): array => [
                $definition->id(),
                $definition->label(),
                $definition->category()->value,
                implode(', ', array_filter([
                    $definition->isAction() ? 'action' : null,
                    $definition->isField() ? 'field' : null,
                ])) ?: 'component',
                $definition->package(),
                $definition->since(),
            ], $definitions),
        );

        $this->components->info(count($definitions).' component(s)');

        return self::SUCCESS;
    }
}
