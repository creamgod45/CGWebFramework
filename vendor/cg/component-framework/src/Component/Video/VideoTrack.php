<?php

namespace Cg\ComponentFramework\Component\Video;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Closure;
use InvalidArgumentException;

class VideoTrack extends Component
{
    public const KINDS = ['subtitles', 'captions', 'descriptions', 'chapters', 'metadata'];

    protected string $view = 'cg-component::Video.VideoTrackView';

    protected string|Closure $source;

    protected string $kind;

    protected string $label;

    protected ?string $language;

    protected bool $default = false;

    final protected function __construct(
        string|Closure $source,
        string $kind,
        string $label,
        ?string $language = null,
    ) {
        if (! in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException('VideoTrack kind 不受支援。');
        }

        if (trim($label) === '') {
            throw new InvalidArgumentException('VideoTrack label 不可為空。');
        }

        if ($language !== null && ! preg_match('/^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/', $language)) {
            throw new InvalidArgumentException('VideoTrack language 格式不合法。');
        }

        if (in_array($kind, ['subtitles', 'captions'], true) && $language === null) {
            throw new InvalidArgumentException('VideoTrack subtitles 或 captions 需要 language。');
        }

        $this->source = $source;
        $this->kind = $kind;
        $this->label = $label;
        $this->language = $language;
    }

    public static function make(
        string|Closure $source,
        string $kind,
        string $label,
        ?string $language = null,
    ): static {
        return new static($source, $kind, $label, $language);
    }

    public function default(bool $condition = true): static
    {
        $this->default = $condition;

        return $this;
    }

    /** @return array{source: string, kind: string, label: string, language: ?string, default: bool} */
    public function resolve(): array
    {
        $source = $this->evaluate($this->source);

        if (! is_string($source) || $source === '' || ! SafeUrl::media($source)) {
            throw new InvalidArgumentException('VideoTrack source 必須是安全的相對、http 或 https 網址。');
        }

        return [
            'source' => $source,
            'kind' => $this->kind,
            'label' => $this->label,
            'language' => $this->language,
            'default' => $this->default,
        ];
    }

    protected function viewData(): array
    {
        return $this->resolve();
    }
}
