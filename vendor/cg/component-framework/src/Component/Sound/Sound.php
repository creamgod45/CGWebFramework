<?php

namespace Cg\ComponentFramework\Component\Sound;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Closure;
use InvalidArgumentException;

class Sound extends Component
{
    public const PRELOADS = ['none', 'metadata', 'auto'];

    public const CROSS_ORIGINS = ['anonymous', 'use-credentials'];

    protected string $view = 'cg-component::Sound.SoundView';

    protected string|Closure $label;

    protected NodeCollection $sources;

    protected NodeCollection $tracks;

    protected NodeCollection $transcript;

    protected string $transcriptLabel = '顯示逐字稿';

    protected bool $transcriptOpen = false;

    protected bool $showLabel = false;

    protected bool $muted = false;

    protected bool $loop = false;

    protected string $preload = 'metadata';

    protected ?string $crossOrigin = null;

    final protected function __construct(string|Closure|null $source, string|Closure $label)
    {
        $this->label = $label;
        $this->sources = new NodeCollection($this, SoundSource::class);
        $this->tracks = new NodeCollection($this, SoundTrack::class);
        $this->transcript = new NodeCollection($this);

        if ($source !== null) {
            $this->sources->add(SoundSource::make($source));
        }
    }

    public static function make(string|Closure|null $source, string|Closure $label = '音訊'): static
    {
        return new static($source, $label);
    }

    public function source(string|Closure $source, ?string $type = null): static
    {
        $this->sources = new NodeCollection($this, SoundSource::class, [SoundSource::make($source, $type)]);

        return $this;
    }

    public function sources(iterable $sources): static
    {
        $this->sources = new NodeCollection($this, SoundSource::class, $sources);

        return $this;
    }

    public function addSource(SoundSource $source): static
    {
        $this->sources->add($source);

        return $this;
    }

    public function tracks(iterable $tracks): static
    {
        $this->tracks = new NodeCollection($this, SoundTrack::class, $tracks);

        return $this;
    }

    public function addTrack(SoundTrack $track): static
    {
        $this->tracks->add($track);

        return $this;
    }

    public function transcript(mixed $content, string $label = '顯示逐字稿', bool $open = false): static
    {
        if (trim($label) === '') {
            throw new InvalidArgumentException('Sound transcript label 不可為空。');
        }

        $this->transcript = new NodeCollection($this, items: is_iterable($content) ? $content : [$content]);
        $this->transcriptLabel = $label;
        $this->transcriptOpen = $open;

        return $this;
    }

    public function showLabel(bool $condition = true): static
    {
        $this->showLabel = $condition;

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

    public function preload(string $preload): static
    {
        if (! in_array($preload, self::PRELOADS, true)) {
            throw new InvalidArgumentException('Sound preload 只接受 none、metadata 或 auto。');
        }

        $this->preload = $preload;

        return $this;
    }

    public function crossOrigin(?string $crossOrigin): static
    {
        if ($crossOrigin !== null && ! in_array($crossOrigin, self::CROSS_ORIGINS, true)) {
            throw new InvalidArgumentException('Sound crossOrigin 不受支援。');
        }

        $this->crossOrigin = $crossOrigin;

        return $this;
    }

    protected function viewData(): array
    {
        $label = $this->evaluate($this->label);

        if (! is_string($label) || trim($label) === '') {
            throw new InvalidArgumentException('Sound accessible label 必須是非空字串。');
        }

        $sources = array_map(static fn (SoundSource $source): array => $source->resolve() + [
            'component' => $source,
        ], $this->sources->all());
        $tracks = array_map(static fn (SoundTrack $track): array => $track->resolve() + [
            'component' => $track,
        ], $this->tracks->all());
        $transcriptItems = $this->transcript->all();

        if ($sources === []) {
            throw new InvalidArgumentException('Sound 至少需要一個 SoundSource。');
        }

        if (count(array_filter($tracks, static fn (array $track): bool => $track['default'])) > 1) {
            throw new InvalidArgumentException('Sound 只能有一個 default SoundTrack。');
        }

        return [
            'label' => $label,
            'sources' => $sources,
            'tracks' => $tracks,
            'transcript' => new NodeCollection($this, items: $transcriptItems),
            'hasTranscript' => $transcriptItems !== [],
            'transcriptLabel' => $this->transcriptLabel,
            'transcriptOpen' => $this->transcriptOpen,
            'showLabel' => $this->showLabel,
            'muted' => $this->muted,
            'loop' => $this->loop,
            'preload' => $this->preload,
            'crossOrigin' => $this->crossOrigin,
        ];
    }
}
