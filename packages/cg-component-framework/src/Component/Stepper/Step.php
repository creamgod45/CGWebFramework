<?php

namespace Cg\ComponentFramework\Component\Stepper;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Icon\Icon;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class Step extends Component
{
    public const STATUSES = ['pending', 'current', 'complete', 'error'];

    protected string $view = 'cg-component::Stepper.StepView';

    protected string|Htmlable|Closure $label;

    protected string|Closure|null $description = null;

    protected string|Closure|null $url = null;

    protected string|Closure $status = 'pending';

    protected bool|Closure $disabled = false;

    protected ?Icon $icon = null;

    final protected function __construct(string $key, string|Htmlable|Closure $label)
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $key)) {
            throw new InvalidArgumentException("Step key 不合法 [{$key}]。");
        }

        $this->nodeKey = $key;
        $this->label = $label;
    }

    public static function make(string $key, string|Htmlable|Closure $label): static
    {
        return new static($key, $label);
    }

    public function description(string|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function url(string|Closure|null $url): static
    {
        $this->url = $url;

        return $this;
    }

    public function status(string|Closure $status): static
    {
        if (is_string($status) && ! in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException('Step status 不受支援。');
        }

        $this->status = $status;

        return $this;
    }

    public function complete(bool $condition = true): static
    {
        return $this->status($condition ? 'complete' : 'pending');
    }

    public function current(bool $condition = true): static
    {
        return $this->status($condition ? 'current' : 'pending');
    }

    public function error(bool $condition = true): static
    {
        return $this->status($condition ? 'error' : 'pending');
    }

    public function disabled(bool|Closure $condition = true): static
    {
        $this->disabled = $condition;

        return $this;
    }

    public function icon(string|Icon|null $icon): static
    {
        $this->icon = is_string($icon) ? Icon::make($icon)->size('sm') : $icon;

        return $this;
    }

    /** @return array{label: string|Htmlable, description: ?string, url: ?string, status: string, disabled: bool, icon: ?Icon} */
    public function resolve(): array
    {
        $label = $this->evaluate($this->label);
        $description = $this->evaluate($this->description);
        $url = $this->evaluate($this->url);
        $status = $this->evaluate($this->status);

        if (! is_string($label) && ! $label instanceof Htmlable) {
            throw new InvalidArgumentException("Step [{$this->nodeKey}] label 必須是字串或 Htmlable。");
        }

        if (is_string($label) && trim($label) === '') {
            throw new InvalidArgumentException("Step [{$this->nodeKey}] label 不可為空。");
        }

        if ($description !== null && ! is_string($description)) {
            throw new InvalidArgumentException("Step [{$this->nodeKey}] description 必須是字串或 null。");
        }

        if ($url !== null && (! is_string($url) || ! SafeUrl::link($url))) {
            throw new InvalidArgumentException("Step [{$this->nodeKey}] URL 不安全。");
        }

        if (! is_string($status) || ! in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException("Step [{$this->nodeKey}] status 不受支援。");
        }

        return [
            'label' => $label,
            'description' => $description,
            'url' => $url,
            'status' => $status,
            'disabled' => (bool) $this->evaluate($this->disabled),
            'icon' => $this->icon,
        ];
    }

    protected function viewData(): array
    {
        return $this->resolve();
    }
}
