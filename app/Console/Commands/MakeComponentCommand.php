<?php

namespace App\Console\Commands;

use App\Component\Catalog\ComponentCategory;
use App\Support\Linker\RegistrationWriter;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Throwable;

final class MakeComponentCommand extends Command
{
    protected $signature = 'make:component
        {name : Component class name, for example MetricCard}
        {--type=component : component, field or action}
        {--id= : Stable Catalog id; defaults to kebab-case class name}
        {--label= : Catalog label; defaults to class name}
        {--category= : Catalog category; inferred for field and action}
        {--force : Replace existing class and view files}
        {--dry-run : Show the plan without writing files}
        {--no-register : Create files without changing BuiltinComponents}';

    protected $description = 'Create a co-located Component class and Blade view and register it explicitly';

    public function handle(Filesystem $files): int
    {
        try {
            $definition = $this->definition();
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $classPath = app_path("Component/{$definition['class']}/{$definition['class']}.php");
        $viewPath = app_path("Component/{$definition['class']}/{$definition['class']}View.blade.php");

        if (! $this->option('force') && ($files->exists($classPath) || $files->exists($viewPath))) {
            $this->components->error("Component [{$definition['class']}] 已存在；確認後使用 --force。");

            return self::FAILURE;
        }

        $registration = "['{$definition['id']}', \\App\\Component\\{$definition['class']}\\{$definition['class']}::class, '{$definition['label']}', ComponentCategory::{$definition['category']->name}],";

        if ($this->option('dry-run')) {
            $this->components->info('--dry-run：不會寫入任何檔案。');
            $this->components->twoColumnDetail('Class', $this->relative($classPath));
            $this->components->twoColumnDetail('View', $this->relative($viewPath));
            $this->components->twoColumnDetail(
                'Catalog',
                $this->option('no-register') ? '略過' : $registration,
            );

            return self::SUCCESS;
        }

        try {
            $classStub = $this->stub($files, "component.{$definition['type']}.class.stub", 'component.class.stub');
            $viewStub = $this->stub($files, "component.{$definition['type']}.view.stub", 'component.view.stub');
            $replace = ['{{ class }}' => $definition['class'], '{{ id }}' => $definition['id']];

            $files->ensureDirectoryExists(dirname($classPath));
            $files->put($classPath, str_replace(array_keys($replace), array_values($replace), $classStub));
            $files->put($viewPath, str_replace(array_keys($replace), array_values($replace), $viewStub));
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("已建立 {$this->relative($classPath)} 與共置 Blade view。");

        if ($this->option('no-register')) {
            return self::SUCCESS;
        }

        $catalogPath = app_path('Component/Catalog/BuiltinComponents.php');
        $result = (new RegistrationWriter($catalogPath))->insertBefore(
            '// make:component',
            $registration,
            "['{$definition['id']}',",
        );

        if ($result === RegistrationWriter::MISSING_MARKER) {
            $this->components->warn('找不到 Catalog marker；元件已建立但未註冊。');
            $this->components->twoColumnDetail('請手動加入', $registration);

            return self::FAILURE;
        }

        $this->components->info(
            $result === RegistrationWriter::CREATED
                ? "已註冊 Catalog id [{$definition['id']}]。"
                : "Catalog id [{$definition['id']}] 已存在。",
        );
        $this->components->twoColumnDetail('下一步', 'php artisan component:lint');

        return self::SUCCESS;
    }

    /**
     * @return array{class: string, id: string, label: string, type: string, category: ComponentCategory}
     */
    private function definition(): array
    {
        $name = trim((string) $this->argument('name'));
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $name)) {
            throw new \InvalidArgumentException('Component name 只接受英數、連字號與底線，且必須以字母開頭。');
        }

        $class = Str::studly($name);
        $type = strtolower((string) $this->option('type'));
        if (! in_array($type, ['component', 'field', 'action'], true)) {
            throw new \InvalidArgumentException('Component type 只接受 component、field 或 action。');
        }

        $id = (string) ($this->option('id') ?: Str::kebab($class));
        if (! preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $id)) {
            throw new \InvalidArgumentException("Component id 不合法 [{$id}]。");
        }

        $label = trim((string) ($this->option('label') ?: $class));
        if ($label === '' || str_contains($label, "'") || preg_match('/[\x00-\x1F\x7F]/', $label)) {
            throw new \InvalidArgumentException('Component label 不可為空，且不可包含單引號或控制字元。');
        }

        $defaultCategory = match ($type) {
            'field' => ComponentCategory::Field,
            'action' => ComponentCategory::Action,
            default => ComponentCategory::Content,
        };
        $categoryOption = $this->option('category');
        $category = is_string($categoryOption) && $categoryOption !== ''
            ? ComponentCategory::resolve($categoryOption)
            : $defaultCategory;

        if (($type === 'field' && $category !== ComponentCategory::Field)
            || ($type === 'action' && $category !== ComponentCategory::Action)) {
            throw new \InvalidArgumentException("Component type [{$type}] 必須使用 {$defaultCategory->value} category。");
        }

        return compact('class', 'id', 'label', 'type', 'category');
    }

    private function stub(Filesystem $files, string $preferred, string $fallback): string
    {
        $path = base_path('stubs/'.$preferred);
        if (! $files->exists($path)) {
            $path = base_path('stubs/'.$fallback);
        }

        if (! $files->exists($path)) {
            throw new \RuntimeException("找不到 Component stub [{$preferred}]。");
        }

        return $files->get($path);
    }

    private function relative(string $path): string
    {
        return str_replace(base_path().DIRECTORY_SEPARATOR, '', $path);
    }
}
