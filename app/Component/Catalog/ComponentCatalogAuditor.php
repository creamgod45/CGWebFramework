<?php

namespace App\Component\Catalog;

use App\Component\Component;
use Illuminate\Filesystem\Filesystem;
use ReflectionClass;
use Throwable;

final class ComponentCatalogAuditor
{
    public function __construct(private readonly Filesystem $files) {}

    /**
     * @return array{errors: list<string>, warnings: list<string>, stats: array<string, int>}
     */
    public function audit(ComponentCatalog $catalog): array
    {
        $errors = [];
        $warnings = [];
        $registeredClasses = [];

        foreach ($catalog->all() as $definition) {
            $registeredClasses[$definition->componentClass()] = $definition->id();
            $this->auditDefinition($definition, $errors, $warnings);
        }

        $discovered = $this->discoverTopLevelComponents();

        foreach ($discovered as $class) {
            if (! isset($registeredClasses[$class])) {
                $errors[] = "Top-level Component [{$class}] 未註冊 Catalog。";
            }
        }

        foreach ($registeredClasses as $class => $id) {
            if (! in_array($class, $discovered, true)) {
                $warnings[] = "Catalog [{$id}] class 不符合 app/Component/{Name}/{Name}.php top-level 慣例。";
            }
        }

        sort($errors);
        sort($warnings);

        return [
            'errors' => $errors,
            'warnings' => $warnings,
            'stats' => [
                'registered' => $catalog->count(),
                'discovered' => count($discovered),
                'errors' => count($errors),
                'warnings' => count($warnings),
            ],
        ];
    }

    /** @param list<string> $errors
     * @param  list<string>  $warnings
     */
    private function auditDefinition(
        ComponentDefinition $definition,
        array &$errors,
        array &$warnings,
    ): void {
        $class = $definition->componentClass();

        try {
            $reflection = new ReflectionClass($class);
        } catch (Throwable $exception) {
            $errors[] = "Catalog [{$definition->id()}] class 無法載入：{$exception->getMessage()}";

            return;
        }

        if ($reflection->isAbstract() || ! $reflection->isSubclassOf(Component::class)) {
            $errors[] = "Catalog [{$definition->id()}] 必須指向 concrete Component。";
        }

        if (! $reflection->hasMethod('make')
            || ! $reflection->getMethod('make')->isPublic()
            || ! $reflection->getMethod('make')->isStatic()) {
            $errors[] = "Catalog [{$definition->id()}] 缺少 public static make() factory。";
        }

        if ($definition->isField() && $definition->category() !== ComponentCategory::Field) {
            $errors[] = "Catalog [{$definition->id()}] 實作 FieldComponent 但 category 不是 field。";
        }

        if ($definition->isAction() && $definition->category() !== ComponentCategory::Action) {
            $errors[] = "Catalog [{$definition->id()}] 實作 ActionComponent 但 category 不是 action。";
        }

        $view = $reflection->getDefaultProperties()['view'] ?? null;
        if (! is_string($view) || $view === '') {
            $errors[] = "Catalog [{$definition->id()}] 沒有預設 view。";
        } elseif (($path = $this->viewPath($view)) === null) {
            $warnings[] = "Catalog [{$definition->id()}] 使用外部 view [{$view}]，無法做共置檢查。";
        } elseif (! $this->files->exists($path)) {
            $errors[] = "Catalog [{$definition->id()}] view 不存在 [{$view}]。";
        }

        if (! preg_match('/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', $definition->since())) {
            $errors[] = "Catalog [{$definition->id()}] since 不是 SemVer [{$definition->since()}]。";
        }
    }

    /** @return list<class-string<Component>> */
    private function discoverTopLevelComponents(): array
    {
        $classes = [];

        foreach ($this->files->directories(app_path('Component')) as $directory) {
            $name = basename($directory);
            $path = $directory.'/'.$name.'.php';
            $class = "App\\Component\\{$name}\\{$name}";

            if (! $this->files->exists($path) || ! class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);
            if (! $reflection->isAbstract() && $reflection->isSubclassOf(Component::class)) {
                $classes[] = $class;
            }
        }

        sort($classes);

        return $classes;
    }

    private function viewPath(string $view): ?string
    {
        if (! str_starts_with($view, 'cg-component::')) {
            return null;
        }

        $relative = str_replace('.', '/', substr($view, strlen('cg-component::')));

        return app_path('Component/'.$relative.'.blade.php');
    }
}
