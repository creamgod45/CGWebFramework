<?php

namespace Cg\ComponentFramework\Component\Avatar;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Avatar extends Component
{
    public const SHAPES = ['circle', 'rounded', 'square'];

    public const SIZES = ['xs', 'sm', 'md', 'lg', 'xl', '2xl'];

    public const STATUSES = ['online', 'offline', 'away', 'busy'];

    protected string $view = 'cg-component::Avatar.AvatarView';

    protected string|Closure $name;

    protected string|Closure|null $source;

    protected string|Closure|null $initials = null;

    protected string $shape = 'circle';

    protected string $size = 'md';

    protected ?string $status = null;

    protected bool $eager = false;

    protected bool $decorative = false;

    final protected function __construct(string|Closure $name, string|Closure|null $source = null)
    {
        $this->name = $name;
        $this->source = $source;
    }

    public static function make(string|Closure $name, string|Closure|null $source = null): static
    {
        return new static($name, $source);
    }

    public function source(string|Closure|null $source): static
    {
        $this->source = $source;

        return $this;
    }

    public function initials(string|Closure|null $initials): static
    {
        $this->initials = $initials;

        return $this;
    }

    public function shape(string $shape): static
    {
        if (! in_array($shape, self::SHAPES, true)) {
            throw new InvalidArgumentException('Avatar shape 只接受 circle、rounded 或 square。');
        }

        $this->shape = $shape;

        return $this;
    }

    public function size(string $size): static
    {
        if (! in_array($size, self::SIZES, true)) {
            throw new InvalidArgumentException('Avatar size 不受支援。');
        }

        $this->size = $size;

        return $this;
    }

    public function status(?string $status): static
    {
        if ($status !== null && ! in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException('Avatar status 只接受 online、offline、away、busy 或 null。');
        }

        $this->status = $status;

        return $this;
    }

    public function eager(bool $condition = true): static
    {
        $this->eager = $condition;

        return $this;
    }

    public function decorative(bool $condition = true): static
    {
        $this->decorative = $condition;

        return $this;
    }

    protected function viewData(): array
    {
        $name = $this->evaluate($this->name);
        $source = $this->evaluate($this->source);
        $initials = $this->evaluate($this->initials);

        if (! is_string($name) || trim($name) === '') {
            throw new InvalidArgumentException('Avatar name 必須是非空字串。');
        }

        if ($source !== null && (! is_string($source) || $source === '' || ! SafeUrl::media($source))) {
            throw new InvalidArgumentException('Avatar source 必須是安全的相對、http 或 https 網址。');
        }

        if ($initials !== null && (! is_string($initials) || trim($initials) === '')) {
            throw new InvalidArgumentException('Avatar initials 必須是非空字串或 null。');
        }

        $initials ??= $this->deriveInitials($name);

        if (Str::length($initials) > 3) {
            throw new InvalidArgumentException('Avatar initials 最多 3 個字元。');
        }

        return [
            'name' => $name,
            'source' => $source,
            'initials' => Str::upper($initials),
            'shape' => $this->shape,
            'size' => $this->size,
            'status' => $this->status,
            'loading' => $this->eager ? 'eager' : 'lazy',
            'decorative' => $this->decorative,
        ];
    }

    private function deriveInitials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($parts) > 1) {
            return Str::substr($parts[0], 0, 1).Str::substr($parts[array_key_last($parts)], 0, 1);
        }

        return Str::substr($name, 0, 2);
    }
}
