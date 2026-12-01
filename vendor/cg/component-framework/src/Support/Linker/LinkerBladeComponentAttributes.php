<?php

namespace Cg\ComponentFramework\Support\Linker;

use InvalidArgumentException;

/**
 * 讓產生 HTML 屬性的 @linkerBind 也能寫在 Blade <x-*> 元件上。
 *
 * Laravel 先編譯元件標籤，之後才編譯 custom directive；元件 parser 又只認 @class / @style。
 * 這裡先把 directive 換成 parser 認得的 bound attribute，
 * 等元件展開後再把原始 PHP expression 填回去。
 */
final class LinkerBladeComponentAttributes
{
    /** @var array<string, string> placeholder => PHP expression */
    private array $expressions = [];

    private int $sequence = 0;

    /**
     * BladeCompiler::prepareStringsForCompilationUsing hook。
     */
    public function prepare(string $template): string
    {
        $this->expressions = [];

        $length = strlen($template);
        $output = '';

        for ($offset = 0; $offset < $length;) {
            if (substr_compare($template, '{{--', $offset, 4) === 0) {
                [$block, $offset] = $this->protectedBlock($template, $offset, '--}}');
                $output .= $block;

                continue;
            }

            if ($this->startsDirective($template, $offset, '@verbatim')) {
                [$block, $offset] = $this->protectedBlock($template, $offset, '@endverbatim');
                $output .= $block;

                continue;
            }

            if ($this->startsComponentTag($template, $offset)) {
                [$tag, $offset] = $this->componentTag($template, $offset);
                $output .= $tag;

                continue;
            }

            $output .= $template[$offset];
            $offset++;
        }

        return $output;
    }

    /**
     * BladeCompiler::precompiler hook。此時 <x-*> 已展開，custom directive 尚未編譯。
     */
    public function restore(string $template): string
    {
        foreach ($this->expressions as $placeholder => $expression) {
            $template = str_replace(
                $placeholder,
                '\\Cg\ComponentFramework\\Support\\Linker\\LinkerAttributes::bindingValue('.$expression.')',
                $template,
            );
        }

        $this->expressions = [];

        return $template;
    }

    /** @return array{string, int} */
    private function componentTag(string $template, int $offset): array
    {
        $length = strlen($template);
        $output = '';
        $quote = null;

        while ($offset < $length) {
            $character = $template[$offset];

            if ($quote !== null) {
                $output .= $character;
                $offset++;

                if ($character === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($character === '"' || $character === "'") {
                $quote = $character;
                $output .= $character;
                $offset++;

                continue;
            }

            if ($this->startsDirective($template, $offset, '@linkerBind')) {
                [$expression, $offset] = $this->directiveExpression($template, $offset);
                $placeholder = $this->placeholder();
                $this->expressions[$placeholder] = $expression;
                $output .= ':data-linker-bind="'.$placeholder.'"';

                continue;
            }

            $output .= $character;
            $offset++;

            if ($character === '>') {
                return [$output, $offset];
            }
        }

        return [$output, $offset];
    }

    /** @return array{string, int} */
    private function directiveExpression(string $template, int $offset): array
    {
        $expressionStart = $offset + strlen('@linkerBind');
        $length = strlen($template);

        while ($expressionStart < $length && ctype_space($template[$expressionStart])) {
            $expressionStart++;
        }

        if (($template[$expressionStart] ?? null) !== '(') {
            throw new InvalidArgumentException('@linkerBind 在 Blade 元件內需要使用 (...)');
        }

        $expressionEnd = $this->closingParenthesis($template, $expressionStart);

        if ($expressionEnd === null) {
            throw new InvalidArgumentException('@linkerBind 缺少結尾的 )');
        }

        return [
            trim(substr($template, $expressionStart + 1, $expressionEnd - $expressionStart - 1)),
            $expressionEnd + 1,
        ];
    }

    private function closingParenthesis(string $template, int $opening): ?int
    {
        $tokens = token_get_all('<?php '.substr($template, $opening));
        $consumed = 0;
        $depth = 0;

        foreach ($tokens as $token) {
            if (is_array($token)) {
                if ($token[0] !== T_OPEN_TAG) {
                    $consumed += strlen($token[1]);
                }

                continue;
            }

            $consumed += strlen($token);

            if ($token === '(') {
                $depth++;
            } elseif ($token === ')' && --$depth === 0) {
                return $opening + $consumed - 1;
            }
        }

        return null;
    }

    /** @return array{string, int} */
    private function protectedBlock(string $template, int $offset, string $ending): array
    {
        $end = strpos($template, $ending, $offset);

        if ($end === false) {
            return [substr($template, $offset), strlen($template)];
        }

        $end += strlen($ending);

        return [substr($template, $offset, $end - $offset), $end];
    }

    private function startsComponentTag(string $template, int $offset): bool
    {
        return substr_compare($template, '<x-', $offset, 3) === 0
            || substr_compare($template, '<x:', $offset, 3) === 0;
    }

    private function startsDirective(string $template, int $offset, string $directive): bool
    {
        if (($template[$offset - 1] ?? null) === '@') {
            return false;
        }

        if (substr_compare($template, $directive, $offset, strlen($directive)) !== 0) {
            return false;
        }

        $next = $template[$offset + strlen($directive)] ?? null;

        return $next === null || ! preg_match('/[A-Za-z0-9_]/', $next);
    }

    private function placeholder(): string
    {
        return '__CG_LINKER_BIND_'.spl_object_id($this).'_'.++$this->sequence.'__';
    }
}
