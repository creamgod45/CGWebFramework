<?php

namespace App\Component\Greeting;

use Cg\ComponentFramework\Component\Component;

/**
 * 覆寫範例二：專案自己的元件。
 *
 * 繼承套件的 Component 基底，view 放在專案的 resources/views/cg/greeting.blade.php，
 * 並在 config/cg-components.php 的 extensions 註冊（目錄掃描不會自動公開元件）。
 */
class Greeting extends Component
{
    protected string $view = 'cg.greeting';

    final protected function __construct(protected string $name) {}

    public static function make(string $name): static
    {
        return new static($name);
    }

    protected function viewData(): array
    {
        return ['name' => $this->name];
    }
}
