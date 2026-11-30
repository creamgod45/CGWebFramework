<?php

namespace Cg\ComponentFramework\Component\Sound;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Closure;
use InvalidArgumentException;

class SoundSource extends Component
{
    protected string $view = 'cg-component::Sound.SoundSourceView';

    protected string|Closure $source;

    protected ?string $type;

    final protected function __construct(string|Closure $source, ?string $type = null)
    {
        if ($type !== null && ! preg_match('/^audio\/[a-z0-9][a-z0-9.+-]*$/i', $type)) {
            throw new InvalidArgumentException('SoundSource type 必須是 audio MIME type。');
        }

        $this->source = $source;
        $this->type = $type === null ? null : strtolower($type);
    }

    public static function make(string|Closure $source, ?string $type = null): static
    {
        return new static($source, $type);
    }

    /** @return array{source: string, type: ?string} */
    public function resolve(): array
    {
        $source = $this->evaluate($this->source);

        if (! is_string($source) || $source === '' || ! SafeUrl::media($source)) {
            throw new InvalidArgumentException('SoundSource source 必須是安全的相對、http 或 https 網址。');
        }

        return ['source' => $source, 'type' => $this->type];
    }

    protected function viewData(): array
    {
        return $this->resolve();
    }
}
