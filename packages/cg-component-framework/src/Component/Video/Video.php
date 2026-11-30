<?php

namespace Cg\ComponentFramework\Component\Video;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Closure;
use InvalidArgumentException;

class Video extends Component
{
    public const PRELOADS = ['none', 'metadata', 'auto'];

    public const CROSS_ORIGINS = ['anonymous', 'use-credentials'];

    protected string $view = 'cg-component::Video.VideoView';

    protected string|Closure $label;

    protected NodeCollection $sources;

    protected NodeCollection $tracks;

    protected string|Closure|null $poster = null;

    protected bool $controls = true;

    protected bool $autoplay = false;

    protected bool $muted = false;

    protected bool $loop = false;

    protected bool $playsInline = true;

    protected string $preload = 'metadata';

    protected ?string $crossOrigin = null;

    protected ?int $width = null;

    protected ?int $height = null;

    final protected function __construct(string|Closure|null $source, string|Closure $label)
    {
        $this->label = $label;
        $this->sources = new NodeCollection($this, VideoSource::class);
        $this->tracks = new NodeCollection($this, VideoTrack::class);

        if ($source !== null) {
            $this->sources->add(VideoSource::make($source));
        }
    }

    public static function make(string|Closure|null $source, string|Closure $label = '影片'): static
    {
        return new static($source, $label);
    }

    public function source(string|Closure $source, ?string $type = null): static
    {
        $this->sources = new NodeCollection($this, VideoSource::class, [VideoSource::make($source, $type)]);

        return $this;
    }

    public function sources(iterable $sources): static
    {
        $this->sources = new NodeCollection($this, VideoSource::class, $sources);

        return $this;
    }

    public function addSource(VideoSource $source): static
    {
        $this->sources->add($source);

        return $this;
    }

    public function tracks(iterable $tracks): static
    {
        $this->tracks = new NodeCollection($this, VideoTrack::class, $tracks);

        return $this;
    }

    public function addTrack(VideoTrack $track): static
    {
        $this->tracks->add($track);

        return $this;
    }

    public function poster(string|Closure|null $poster): static
    {
        $this->poster = $poster;

        return $this;
    }

    public function controls(bool $condition = true): static
    {
        $this->controls = $condition;

        return $this;
    }

    public function autoplay(bool $condition = true): static
    {
        $this->autoplay = $condition;

        if ($condition) {
            $this->muted = true;
        }

        return $this;
    }

    public function muted(bool $condition = true): static
    {
        $this->muted = $condition;

        return $this;
    }

    public function loop(bool $condition = true): static
    {
        $this->loop = $condition;

        return $this;
    }

    public function playsInline(bool $condition = true): static
    {
        $this->playsInline = $condition;

        return $this;
    }

    public function preload(string $preload): static
    {
        if (! in_array($preload, self::PRELOADS, true)) {
            throw new InvalidArgumentException('Video preload 只接受 none、metadata 或 auto。');
        }

        $this->preload = $preload;

        return $this;
    }

    public function crossOrigin(?string $crossOrigin): static
    {
        if ($crossOrigin !== null && ! in_array($crossOrigin, self::CROSS_ORIGINS, true)) {
            throw new InvalidArgumentException('Video crossOrigin 不受支援。');
        }

        $this->crossOrigin = $crossOrigin;

        return $this;
    }

    public function dimensions(?int $width, ?int $height): static
    {
        if (($width !== null && $width < 1) || ($height !== null && $height < 1)) {
            throw new InvalidArgumentException('Video width 與 height 必須是正整數。');
        }

        $this->width = $width;
        $this->height = $height;

        return $this;
    }

    protected function viewData(): array
    {
        $label = $this->evaluate($this->label);
        $poster = $this->evaluate($this->poster);

        if (! is_string($label) || trim($label) === '') {
            throw new InvalidArgumentException('Video accessible label 必須是非空字串。');
        }

        if ($poster !== null && (! is_string($poster) || $poster === '' || ! SafeUrl::media($poster))) {
            throw new InvalidArgumentException('Video poster 必須是安全的相對、http 或 https 網址。');
        }

        $sources = array_map(static fn (VideoSource $source): array => $source->resolve() + [
            'component' => $source,
        ], $this->sources->all());
        $tracks = array_map(static fn (VideoTrack $track): array => $track->resolve() + [
            'component' => $track,
        ], $this->tracks->all());

        if ($sources === []) {
            throw new InvalidArgumentException('Video 至少需要一個 VideoSource。');
        }

        if (count(array_filter($tracks, static fn (array $track): bool => $track['default'])) > 1) {
            throw new InvalidArgumentException('Video 只能有一個 default VideoTrack。');
        }

        if ($this->autoplay && ! $this->muted) {
            throw new InvalidArgumentException('Video autoplay 必須同時 muted。');
        }

        if ($this->autoplay && ! $this->controls) {
            throw new InvalidArgumentException('Video autoplay 必須保留 controls。');
        }

        return [
            'label' => $label,
            'poster' => $poster,
            'sources' => $sources,
            'tracks' => $tracks,
            'controls' => $this->controls,
            'autoplay' => $this->autoplay,
            'muted' => $this->muted,
            'loop' => $this->loop,
            'playsInline' => $this->playsInline,
            'preload' => $this->preload,
            'crossOrigin' => $this->crossOrigin,
            'width' => $this->width,
            'height' => $this->height,
        ];
    }
}
