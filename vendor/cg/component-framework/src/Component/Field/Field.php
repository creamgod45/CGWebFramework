<?php

namespace Cg\ComponentFramework\Component\Field;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Concerns\HasLinkerCall;
use Cg\ComponentFramework\Component\Contracts\FieldComponent;
use Cg\ComponentFramework\Component\Label\Label;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use InvalidArgumentException;

abstract class Field extends Component implements FieldComponent
{
    use HasLinkerCall;

    protected string $name;

    protected string|Htmlable|Closure|null $label;

    protected ?string $fieldId = null;

    protected string|Closure|null $helperText = null;

    protected string|Closure|null $errorMessage = null;

    protected string $errorBag = 'default';

    protected bool|Closure $required = false;

    protected bool|Closure $disabled = false;

    protected bool|Closure $readOnly = false;

    protected function __construct(string $name, string|Htmlable|Closure|null $label = null)
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*(?:\[[A-Za-z0-9_.-]*\])*$/', $name)) {
            throw new InvalidArgumentException("Field name 不合法 [{$name}]。");
        }

        $this->name = $name;
        $this->label = $label;
    }

    public function id(?string $id): static
    {
        if ($id !== null && ! preg_match('/^[A-Za-z][A-Za-z0-9_:.-]*$/', $id)) {
            throw new InvalidArgumentException("Field id 不合法 [{$id}]。");
        }

        $this->fieldId = $id;

        return $this;
    }

    public function label(string|Htmlable|Closure|null $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function helperText(string|Closure|null $text): static
    {
        $this->helperText = $text;

        return $this;
    }

    public function error(string|Closure|null $message, string $bag = 'default'): static
    {
        $this->errorMessage = $message;
        $this->errorBag = $bag;

        return $this;
    }

    public function errorBag(string $bag): static
    {
        $this->errorBag = $bag;

        return $this;
    }

    public function required(bool|Closure $condition = true): static
    {
        $this->required = $condition;

        return $this;
    }

    public function disabled(bool|Closure $condition = true): static
    {
        $this->disabled = $condition;

        return $this;
    }

    public function readOnly(bool|Closure $condition = true): static
    {
        $this->readOnly = $condition;

        return $this;
    }

    public function state(string $key): static
    {
        if (! preg_match('/^@?[A-Za-z][A-Za-z0-9_.-]*$/', $key)) {
            throw new InvalidArgumentException("不合法的 state key [{$key}]。");
        }

        return $this->attribute('data-state-bind', $key);
    }

    public function live(
        string $method,
        string|array|null $args = null,
        ?int $debounce = 300,
        array $extra = [],
    ): static {
        return $this->linkerCall(
            $method,
            args: $args ?? $this->name,
            extra: $extra,
            on: $this->defaultLiveEvent(),
            debounce: $debounce,
            prevent: false,
        );
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getId(): string
    {
        return $this->fieldId ?? 'cg-field-'.Str::slug(
            preg_replace('/[^A-Za-z0-9]+/', '-', $this->name) ?: $this->name
        );
    }

    protected function defaultLiveEvent(): string
    {
        return 'input';
    }

    protected function fieldViewData(): array
    {
        $id = $this->getId();
        $label = $this->evaluate($this->label);
        $helperText = $this->evaluate($this->helperText);
        $error = $this->resolvedError();
        $required = (bool) $this->evaluate($this->required);
        $helperId = filled($helperText) ? $id.'-help' : null;
        $errorId = filled($error) ? $id.'-error' : null;

        return [
            'name' => $this->name,
            'id' => $id,
            'label' => $label,
            'labelComponent' => $label === null ? null : Label::make($label, $id)->required($required),
            'helperText' => $helperText,
            'helperId' => $helperId,
            'error' => $error,
            'errorId' => $errorId,
            'describedBy' => implode(' ', array_filter([$helperId, $errorId])),
            'required' => $required,
            'disabled' => (bool) $this->evaluate($this->disabled),
            'readOnly' => (bool) $this->evaluate($this->readOnly),
        ];
    }

    protected function oldValue(mixed $default = null): mixed
    {
        return session()->getOldInput($this->name, $default);
    }

    protected function resolvedError(): ?string
    {
        $explicit = $this->evaluate($this->errorMessage);

        if (filled($explicit)) {
            return (string) $explicit;
        }

        $errors = session()->get('errors');

        return $errors instanceof ViewErrorBag
            ? ($errors->getBag($this->errorBag)->first($this->name) ?: null)
            : null;
    }
}
