<?php

namespace Cg\ComponentFramework\Component\SearchInput;

use Cg\ComponentFramework\Component\TextInput\TextInput;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class SearchInput extends TextInput
{
    protected string $view = 'cg-component::SearchInput.SearchInputView';

    protected string $inputType = 'search';

    protected bool|Closure $clearable = true;

    protected string $clearLabel = '清除搜尋內容';

    protected string|Htmlable|Closure|null $submitLabel = null;

    public function type(string $type): static
    {
        if ($type !== 'search') {
            throw new InvalidArgumentException('SearchInput type 固定為 search。');
        }

        return $this;
    }

    public function clearable(bool|Closure $condition = true, string $label = '清除搜尋內容'): static
    {
        if ($condition === true && trim($label) === '') {
            throw new InvalidArgumentException('SearchInput clear label 不可為空。');
        }

        $this->clearable = $condition;
        $this->clearLabel = $label;

        return $this;
    }

    public function submitButton(string|Htmlable|Closure|null $label = '搜尋'): static
    {
        $this->submitLabel = $label;

        return $this;
    }

    protected function viewData(): array
    {
        $data = parent::viewData();
        $submitLabel = $this->evaluate($this->submitLabel);
        $clearable = (bool) $this->evaluate($this->clearable);

        if ($submitLabel !== null && ! is_string($submitLabel) && ! $submitLabel instanceof Htmlable) {
            throw new InvalidArgumentException('SearchInput submit label Closure 必須回傳字串、Htmlable 或 null。');
        }

        if (is_string($submitLabel) && trim($submitLabel) === '') {
            throw new InvalidArgumentException('SearchInput submit label 不可為空。');
        }

        if ($clearable && trim($this->clearLabel) === '') {
            throw new InvalidArgumentException('SearchInput clear label 不可為空。');
        }

        return $data + [
            'clearable' => $clearable,
            'clearLabel' => $this->clearLabel,
            'submitLabel' => $submitLabel,
        ];
    }
}
