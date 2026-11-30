<?php

namespace Cg\ComponentFramework\Component\Image;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Closure;
use InvalidArgumentException;

class Image extends Component
{
    public const FITS = ['contain', 'cover', 'fill', 'none', 'scale-down'];

    protected string $view = 'cg-component::Image.ImageView';

    protected string|Closure $source;

    protected string|Closure $alt;

    protected ?int $width = null;

    protected ?int $height = null;

    protected string $fit = 'cover';

    protected string $loading = 'lazy';

    final protected function __construct(string|Closure $source, string|Closure $alt)
    {
        $this->source = $source;
        $this->alt = $alt;
    }

    public static function make(string|Closure $source, string|Closure $alt = ''): static
    {
        return new static($source, $alt);
    }

    public function dimensions(?int $width, ?int $height): static
    {
        if (($width !== null && $width < 1) || ($height !== null && $height < 1)) {
            throw new InvalidArgumentException('Image width 與 height 必須是正整數。');
        }

        $this->width = $width;
        $this->height = $height;

        return $this;
    }

    public function fit(string $fit): static
    {
        if (! in_array($fit, self::FITS, true)) {
            throw new InvalidArgumentException('Image fit 可用：'.implode(', ', self::FITS).'。');
        }

        $this->fit = $fit;

        return $this;
    }

    public function eager(bool $condition = true): static
    {
        $this->loading = $condition ? 'eager' : 'lazy';

        return $this;
    }

    protected function viewData(): array
    {
        $source = (string) $this->evaluate($this->source);

        if ($source === '' || ! SafeUrl::media($source)) {
            throw new InvalidArgumentException('Image source 必須是安全的相對、http 或 https 網址。');
        }

        return [
            'source' => $source,
            'alt' => (string) $this->evaluate($this->alt),
            'width' => $this->width,
            'height' => $this->height,
            'fit' => $this->fit,
            'loading' => $this->loading,
        ];
    }
}
