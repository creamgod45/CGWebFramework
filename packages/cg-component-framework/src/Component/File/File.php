<?php

namespace Cg\ComponentFramework\Component\File;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Icon\Icon;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

class File extends Component
{
    public const TARGETS = ['_self', '_blank'];

    public const VARIANTS = ['default', 'compact'];

    protected string $view = 'cg-component::File.FileView';

    protected string|Htmlable|Closure $name;

    protected string|Closure $url;

    protected string|Htmlable|Closure|null $description = null;

    protected int|Closure|null $sizeBytes = null;

    protected string|Closure|null $mimeType = null;

    protected DateTimeInterface|Closure|null $modifiedAt = null;

    protected ?Icon $icon = null;

    protected bool|string $download = false;

    protected string $target = '_self';

    protected string $variant = 'default';

    protected bool|Closure $disabled = false;

    final protected function __construct(string|Htmlable|Closure $name, string|Closure $url)
    {
        $this->name = $name;
        $this->url = $url;
    }

    public static function make(string|Htmlable|Closure $name, string|Closure $url): static
    {
        return new static($name, $url);
    }

    public function description(string|Htmlable|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function sizeBytes(int|Closure|null $bytes): static
    {
        if (is_int($bytes) && $bytes < 0) {
            throw new InvalidArgumentException('File sizeBytes 不可小於 0。');
        }

        $this->sizeBytes = $bytes;

        return $this;
    }

    public function mimeType(string|Closure|null $mimeType): static
    {
        $this->mimeType = $mimeType;

        return $this;
    }

    public function modifiedAt(DateTimeInterface|Closure|null $modifiedAt): static
    {
        $this->modifiedAt = $modifiedAt;

        return $this;
    }

    public function icon(string|Icon|null $icon): static
    {
        $this->icon = is_string($icon) ? Icon::make($icon)->size('lg') : $icon;

        return $this;
    }

    public function download(bool|string $filename = true): static
    {
        if (is_string($filename) && (! $this->isSafeFilename($filename))) {
            throw new InvalidArgumentException('File download filename 不合法。');
        }

        $this->download = $filename;

        return $this;
    }

    public function newTab(bool $condition = true): static
    {
        $this->target = $condition ? '_blank' : '_self';

        return $this;
    }

    public function variant(string $variant): static
    {
        if (! in_array($variant, self::VARIANTS, true)) {
            throw new InvalidArgumentException('File variant 只接受 default 或 compact。');
        }

        $this->variant = $variant;

        return $this;
    }

    public function disabled(bool|Closure $condition = true): static
    {
        $this->disabled = $condition;

        return $this;
    }

    protected function viewData(): array
    {
        $name = $this->evaluate($this->name);
        $url = $this->evaluate($this->url);
        $description = $this->evaluate($this->description);
        $sizeBytes = $this->evaluate($this->sizeBytes);
        $mimeType = $this->evaluate($this->mimeType);
        $modifiedAt = $this->evaluate($this->modifiedAt);

        $this->assertContent($name, 'name', false);
        $this->assertContent($description, 'description');

        if (! is_string($url) || $url === '' || ! SafeUrl::http($url)) {
            throw new InvalidArgumentException('File URL 必須是安全的相對、http 或 https 網址。');
        }

        if ($sizeBytes !== null && (! is_int($sizeBytes) || $sizeBytes < 0)) {
            throw new InvalidArgumentException('File sizeBytes 必須是非負整數或 null。');
        }

        if ($mimeType !== null && (! is_string($mimeType) || ! preg_match('/^[a-z0-9][a-z0-9.+-]*\/[a-z0-9][a-z0-9.+-]*$/i', $mimeType))) {
            throw new InvalidArgumentException('File mimeType 必須是合法 MIME type 或 null。');
        }

        if ($modifiedAt !== null && ! $modifiedAt instanceof DateTimeInterface) {
            throw new InvalidArgumentException('File modifiedAt 必須實作 DateTimeInterface 或為 null。');
        }

        return [
            'name' => $name,
            'url' => $url,
            'description' => $description,
            'size' => $sizeBytes === null ? null : $this->humanSize($sizeBytes),
            'mimeType' => $mimeType === null ? null : strtolower($mimeType),
            'modifiedAt' => $modifiedAt?->format('Y-m-d H:i'),
            'extension' => $this->extension($url, $name),
            'icon' => $this->icon ?? Icon::make('file')->size('lg'),
            'download' => $this->download,
            'target' => $this->target,
            'rel' => $this->target === '_blank' ? 'noopener noreferrer' : null,
            'variant' => $this->variant,
            'disabled' => (bool) $this->evaluate($this->disabled),
        ];
    }

    private function humanSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) $bytes;
        $unit = 0;

        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }

        return ($unit === 0 ? (string) $bytes : rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.')).' '.$units[$unit];
    }

    private function extension(string $url, string|Htmlable $name): ?string
    {
        $path = parse_url($url, PHP_URL_PATH);
        $candidate = is_string($path) ? pathinfo($path, PATHINFO_EXTENSION) : '';
        $visibleName = $name instanceof Htmlable ? $name->toHtml() : $name;
        $candidate = $candidate !== '' ? $candidate : pathinfo(strip_tags($visibleName), PATHINFO_EXTENSION);

        return $candidate === '' ? null : strtoupper(substr($candidate, 0, 12));
    }

    private function isSafeFilename(string $filename): bool
    {
        return trim($filename) !== ''
            && ! str_contains($filename, '/')
            && ! str_contains($filename, '\\')
            && ! preg_match('/[\x00-\x1F\x7F]/', $filename)
            && mb_strlen($filename) <= 255;
    }

    private function assertContent(mixed $value, string $property, bool $nullable = true): void
    {
        if ($nullable && $value === null) {
            return;
        }

        if (! is_string($value) && ! $value instanceof Htmlable) {
            throw new InvalidArgumentException("File {$property} 必須是字串或 Htmlable。");
        }

        if (is_string($value) && trim($value) === '') {
            throw new InvalidArgumentException("File {$property} 不可為空。");
        }
    }
}
