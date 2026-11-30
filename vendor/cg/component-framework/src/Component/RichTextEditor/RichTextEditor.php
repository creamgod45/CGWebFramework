<?php

namespace Cg\ComponentFramework\Component\RichTextEditor;

use Cg\ComponentFramework\Component\Field\Field;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class RichTextEditor extends Field
{
    public const TOOLS = [
        'bold', 'italic', 'underline', 'strike', 'heading2', 'heading3',
        'bulletList', 'orderedList', 'blockquote', 'code', 'undo', 'redo', 'clear',
    ];

    public const HEIGHTS = ['sm', 'md', 'lg'];

    protected string $view = 'cg-component::RichTextEditor.RichTextEditorView';

    protected string|Closure|null $value = null;

    protected string|Closure|null $placeholder = null;

    /** @var array<int, string> */
    protected array $tools = self::TOOLS;

    protected string $height = 'md';

    protected ?int $maxLength = null;

    public static function make(string $name, string|Htmlable|Closure|null $label = null): static
    {
        return new static($name, $label);
    }

    public static function sanitize(string $html): string
    {
        return RichTextSanitizer::sanitize($html);
    }

    public function value(string|Closure|null $value): static
    {
        $this->value = $value;

        return $this;
    }

    public function placeholder(string|Closure|null $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function tools(array $tools): static
    {
        foreach ($tools as $tool) {
            if (! is_string($tool) || ! in_array($tool, self::TOOLS, true)) {
                throw new InvalidArgumentException('RichTextEditor tool 不受支援。');
            }
        }

        $this->tools = array_values(array_unique($tools));

        return $this;
    }

    public function height(string $height): static
    {
        if (! in_array($height, self::HEIGHTS, true)) {
            throw new InvalidArgumentException('RichTextEditor height 只接受 sm、md 或 lg。');
        }

        $this->height = $height;

        return $this;
    }

    public function maxLength(?int $length): static
    {
        if ($length !== null && ($length < 1 || $length > 100_000)) {
            throw new InvalidArgumentException('RichTextEditor maxLength 必須介於 1 到 100000。');
        }

        $this->maxLength = $length;

        return $this;
    }

    protected function viewData(): array
    {
        $rawValue = $this->oldValue($this->evaluate($this->value));
        $placeholder = $this->evaluate($this->placeholder);

        if ($rawValue !== null && ! is_string($rawValue)) {
            throw new InvalidArgumentException('RichTextEditor value 必須是字串或 null。');
        }

        if ($placeholder !== null && ! is_string($placeholder)) {
            throw new InvalidArgumentException('RichTextEditor placeholder 必須是字串或 null。');
        }

        $tools = array_map(fn (string $tool): array => [
            'name' => $tool,
            'label' => $this->toolLabel($tool),
        ], $this->tools);

        return $this->fieldViewData() + [
            'value' => self::sanitize($rawValue ?? ''),
            'placeholder' => $placeholder,
            'tools' => $tools,
            'height' => $this->height,
            'maxLength' => $this->maxLength,
            'stateBinding' => $this->getAttribute('data-state-bind'),
            'linkerBinding' => $this->getAttribute('data-linker-bind'),
        ];
    }

    private function toolLabel(string $tool): string
    {
        return match ($tool) {
            'bold' => '粗體',
            'italic' => '斜體',
            'underline' => '底線',
            'strike' => '刪除線',
            'heading2' => '標題 2',
            'heading3' => '標題 3',
            'bulletList' => '項目清單',
            'orderedList' => '編號清單',
            'blockquote' => '引用',
            'code' => '程式碼',
            'undo' => '復原',
            'redo' => '重做',
            'clear' => '清除格式',
            default => throw new InvalidArgumentException('RichTextEditor tool 不受支援。'),
        };
    }
}
