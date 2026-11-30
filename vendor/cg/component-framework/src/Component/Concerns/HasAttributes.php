<?php

namespace Cg\ComponentFramework\Component\Concerns;

use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

trait HasAttributes
{
    /** @var array<string, mixed> */
    protected array $attributes = [];

    public function attributes(array $attributes): static
    {
        $this->attributes = array_merge($this->attributes, $attributes);

        return $this;
    }

    public function attribute(string $name, mixed $value = true): static
    {
        $this->attributes[$name] = $value;

        return $this;
    }

    public function getAttribute(string $name, mixed $default = null): mixed
    {
        return $this->attributes[$name] ?? $default;
    }

    /** 把 ARIA idref、rel 等空白分隔 token 安全附加到既有屬性。 */
    public function attributeTokens(string $name, string|array $tokens): static
    {
        $current = $this->attributes[$name] ?? '';

        if (! is_scalar($current) && ! $current instanceof \Stringable) {
            throw new InvalidArgumentException("HTML token 屬性 [{$name}] 的既有值必須可轉為字串。");
        }

        $all = preg_split('/\s+/', trim((string) $current)) ?: [];

        foreach ((array) $tokens as $token) {
            if (! is_string($token) || ! preg_match('/^[A-Za-z][A-Za-z0-9_:.-]*$/', $token)) {
                throw new InvalidArgumentException("HTML token 屬性 [{$name}] 包含不合法 token。");
            }

            $all[] = $token;
        }

        $this->attributes[$name] = implode(' ', array_values(array_unique(array_filter($all))));

        return $this;
    }

    public function class(string|array $classes): static
    {
        $current = $this->attributes['class'] ?? [];
        $this->attributes['class'] = array_merge((array) $current, (array) $classes);

        return $this;
    }

    /**
     * Laravel ComponentAttributeBag 用反斜線處理雙引號；原生 HTML parser 不把
     * 反斜線當 escape。框架節點改用標準 HTML entity，避免屬性截斷注入。
     */
    /** @param array<int, string> $except */
    public function attributesHtml(array $defaults = [], array $except = []): HtmlString
    {
        $customAttributes = array_diff_key($this->attributes, array_flip($except));
        $attributes = array_merge($defaults, $customAttributes);
        $defaultClasses = (array) ($defaults['class'] ?? []);
        $customClasses = (array) ($customAttributes['class'] ?? []);
        $classes = Arr::toCssClasses(array_merge($defaultClasses, $customClasses));

        if ($classes !== '') {
            $attributes['class'] = $classes;
        } else {
            unset($attributes['class']);
        }

        $html = [];

        foreach ($attributes as $name => $value) {
            if (! preg_match('/^[A-Za-z_:][A-Za-z0-9:._-]*$/', (string) $name)) {
                throw new InvalidArgumentException("不合法的 HTML 屬性名稱 [{$name}]。");
            }

            if ($value === null || $value === false) {
                continue;
            }

            if (is_array($value) || is_object($value) && ! method_exists($value, '__toString')) {
                throw new InvalidArgumentException("HTML 屬性 [{$name}] 的值必須是 scalar 或 Stringable。");
            }

            $html[] = $value === true
                ? e((string) $name).'=""'
                : e((string) $name).'="'.e((string) $value).'"';
        }

        return new HtmlString(implode(' ', $html));
    }
}
