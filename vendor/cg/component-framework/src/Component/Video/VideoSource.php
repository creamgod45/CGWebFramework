<?php

namespace Cg\ComponentFramework\Component\Video;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Closure;
use InvalidArgumentException;

class VideoSource extends Component
{
    protected string $view = 'cg-component::Video.VideoSourceView';

    protected string|Closure $source;

    protected ?string $type;

    final protected function __construct(string|Closure $source, ?string $type = null)
    {
        $this->source = $source;
        $this->type = $this->validateType($type);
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
            throw new InvalidArgumentException('VideoSource source 必須是安全的相對、http 或 https 網址。');
        }

        return ['source' => $source, 'type' => $this->type];
    }

    protected function viewData(): array
    {
        return $this->resolve();
    }

    private function validateType(?string $type): ?string
    {
        if ($type !== null && ! preg_match('/^[a-z0-9][a-z0-9.+-]*\/[a-z0-9][a-z0-9.+-]*$/i', $type)) {
            throw new InvalidArgumentException('VideoSource type 必須是合法 MIME type。');
        }

        return $type === null ? null : strtolower($type);
    }
}
