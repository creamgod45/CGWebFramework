<?php

namespace Cg\ComponentFramework\Component\Carousel;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Carousel extends Component
{
    public const ASPECTS = ['auto', 'video', 'square', 'portrait'];

    public const EFFECTS = ['slide', 'fade'];

    protected string $view = 'cg-component::Carousel.CarouselView';

    protected NodeCollection $slides;

    protected string $label = '內容輪播';

    protected ?string $activeSlide = null;

    protected string $stateKey = 'activeSlide';

    protected string $aspect = 'video';

    protected string $effect = 'slide';

    protected bool $controls = true;

    protected bool $indicators = true;

    protected bool $loop = true;

    protected int $autoplaySeconds = 0;

    final protected function __construct(iterable $slides = [])
    {
        $this->slides = new NodeCollection($this, CarouselSlide::class, $slides);
    }

    public static function make(iterable $slides = []): static
    {
        return new static($slides);
    }

    public function slides(iterable $slides): static
    {
        $this->slides = new NodeCollection($this, CarouselSlide::class, $slides);

        return $this;
    }

    public function push(CarouselSlide $slide): static
    {
        $this->slides->add($slide);

        return $this;
    }

    public function label(string $label): static
    {
        if (trim($label) === '') {
            throw new InvalidArgumentException('Carousel accessible label 不可為空。');
        }

        $this->label = $label;

        return $this;
    }

    public function active(?string $key): static
    {
        if ($key !== null && ! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $key)) {
            throw new InvalidArgumentException("Carousel active key 不合法 [{$key}]。");
        }

        $this->activeSlide = $key;

        return $this;
    }

    public function stateKey(string $key): static
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $key)) {
            throw new InvalidArgumentException("Carousel state key 不合法 [{$key}]。");
        }

        $this->stateKey = $key;

        return $this;
    }

    public function aspect(string $aspect): static
    {
        if (! in_array($aspect, self::ASPECTS, true)) {
            throw new InvalidArgumentException('Carousel aspect 不受支援。');
        }

        $this->aspect = $aspect;

        return $this;
    }

    public function effect(string $effect): static
    {
        if (! in_array($effect, self::EFFECTS, true)) {
            throw new InvalidArgumentException('Carousel effect 只接受 slide 或 fade。');
        }

        $this->effect = $effect;

        return $this;
    }

    public function controls(bool $condition = true): static
    {
        $this->controls = $condition;

        return $this;
    }

    public function indicators(bool $condition = true): static
    {
        $this->indicators = $condition;

        return $this;
    }

    public function loop(bool $condition = true): static
    {
        $this->loop = $condition;

        return $this;
    }

    public function autoplay(int $seconds = 5): static
    {
        if ($seconds < 2 || $seconds > 60) {
            throw new InvalidArgumentException('Carousel autoplay 秒數必須介於 2 到 60。');
        }

        $this->autoplaySeconds = $seconds;

        return $this;
    }

    public function withoutAutoplay(): static
    {
        $this->autoplaySeconds = 0;

        return $this;
    }

    protected function viewData(): array
    {
        $slides = array_map(static fn (CarouselSlide $slide): array => $slide->resolve() + [
            'component' => $slide,
            'key' => $slide->key(),
        ], $this->slides->all());

        if ($slides === []) {
            throw new InvalidArgumentException('Carousel 至少需要一個 CarouselSlide。');
        }

        $active = $this->activeSlide ?? $slides[0]['key'];

        if (! collect($slides)->contains(static fn (array $slide): bool => $slide['key'] === $active)) {
            throw new InvalidArgumentException("Carousel active key [{$active}] 不存在。");
        }

        $scope = $this->scopeName();
        $this->renderObject($scope, ['state:read', 'state:write']);

        return [
            'slides' => $slides,
            'activeSlide' => $active,
            'label' => $this->label,
            'stateKey' => $this->stateKey,
            'aspect' => $this->aspect,
            'effect' => $this->effect,
            'controls' => $this->controls && count($slides) > 1,
            'indicators' => $this->indicators && count($slides) > 1,
            'shouldLoop' => $this->loop,
            'autoplayMilliseconds' => count($slides) > 1 ? $this->autoplaySeconds * 1000 : 0,
            'domId' => 'cg-carousel-'.$scope,
        ];
    }

    private function scopeName(): string
    {
        $seed = $this->nodeKey ?? 'instance-'.spl_object_id($this);

        return 'carousel-'.Str::lower(substr(hash('xxh128', $seed), 0, 12));
    }
}
