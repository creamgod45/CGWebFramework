<?php

namespace Cg\ComponentFramework\Component\Alert;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Icon\Icon;
use Cg\ComponentFramework\Enums\NotifyType;
use Cg\ComponentFramework\Schema\Actions;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class Alert extends Component
{
    protected string $view = 'cg-component::Alert.AlertView';

    protected string $kind = 'alert';

    protected string|Htmlable|Closure $message;

    protected string|Htmlable|Closure|null $title = null;

    protected NotifyType $feedbackType = NotifyType::INFO;

    protected string|Icon|null $icon = 'auto';

    protected Actions $actions;

    protected bool $dismissible = false;

    protected string $closeLabel = '關閉通知';

    protected string $visibilityStateKey = 'visible';

    protected function __construct(string|Htmlable|Closure $message)
    {
        $this->message = $message;
        $this->actions = Actions::make();
    }

    public static function make(string|Htmlable|Closure $message): static
    {
        return new static($message);
    }

    public function message(string|Htmlable|Closure $message): static
    {
        $this->message = $message;

        return $this;
    }

    public function title(string|Htmlable|Closure|null $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function type(string|NotifyType $type): static
    {
        $resolved = $type instanceof NotifyType ? $type : NotifyType::tryFrom($type);

        if ($resolved === null) {
            throw new InvalidArgumentException('Alert type 只接受 success、info、warning 或 danger。');
        }

        $this->feedbackType = $resolved;

        return $this;
    }

    public function success(): static
    {
        return $this->type(NotifyType::SUCCESS);
    }

    public function info(): static
    {
        return $this->type(NotifyType::INFO);
    }

    public function warning(): static
    {
        return $this->type(NotifyType::WARNING);
    }

    public function danger(): static
    {
        return $this->type(NotifyType::DANGER);
    }

    public function icon(string|Icon|null $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    public function actions(Actions|iterable $actions): static
    {
        $this->actions = $actions instanceof Actions ? $actions : Actions::make($actions);

        return $this;
    }

    public function dismissible(bool $condition = true, string $label = '關閉通知'): static
    {
        if ($condition && trim($label) === '') {
            throw new InvalidArgumentException('Alert close label 不可為空。');
        }

        $this->dismissible = $condition;
        $this->closeLabel = $label;

        return $this;
    }

    public function visibilityState(string $key): static
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $key)) {
            throw new InvalidArgumentException("Alert visibility state key 不合法 [{$key}]。");
        }

        $this->visibilityStateKey = $key;

        return $this;
    }

    protected function viewData(): array
    {
        if ($this->dismissible) {
            $this->ensureStateScope();
        }

        return $this->feedbackViewData();
    }

    protected function feedbackViewData(): array
    {
        return [
            'kind' => $this->kind,
            'message' => $this->evaluate($this->message),
            'title' => $this->evaluate($this->title),
            'type' => $this->feedbackType->value,
            'icon' => $this->resolveIcon(),
            'actions' => $this->actions,
            'dismissible' => $this->dismissible,
            'closeLabel' => $this->closeLabel,
            'visibilityStateKey' => $this->visibilityStateKey,
            'role' => $this->feedbackType === NotifyType::DANGER ? 'alert' : 'status',
            'live' => $this->feedbackType === NotifyType::DANGER ? 'assertive' : 'polite',
        ];
    }

    private function resolveIcon(): ?Icon
    {
        $icon = $this->icon;

        if ($icon === 'auto') {
            $icon = match ($this->feedbackType) {
                NotifyType::SUCCESS => 'check',
                NotifyType::INFO => 'info',
                NotifyType::WARNING => 'warning',
                NotifyType::DANGER => 'x',
            };
        }

        return is_string($icon) ? Icon::make($icon) : $icon;
    }

    private function ensureStateScope(): void
    {
        $seed = $this->nodeKey ?? $this->kind.'-'.spl_object_id($this);
        $scope = $this->kind.'-'.Str::lower(substr(hash('xxh128', $seed), 0, 12));

        $this->renderObject($scope, ['state:read', 'state:write']);
        $this->attribute('data-state-init', $this->visibilityStateKey.'=true');
    }
}
