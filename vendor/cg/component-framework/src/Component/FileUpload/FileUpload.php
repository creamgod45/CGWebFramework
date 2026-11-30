<?php

namespace Cg\ComponentFramework\Component\FileUpload;

use Cg\ComponentFramework\Component\Contracts\RequiresMultipart;
use Cg\ComponentFramework\Component\Field\Field;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;

/** @phpstan-consistent-constructor */
class FileUpload extends Field implements RequiresMultipart
{
    protected string $view = 'cg-component::FileUpload.FileUploadView';

    /** @var array<int, string> */
    protected array $acceptedTypes = [];

    protected bool|Closure $multiple = false;

    protected ?string $capture = null;

    protected ?int $maxFiles = null;

    protected ?int $maxSizeKilobytes = null;

    public static function make(string $name, string|Htmlable|Closure|null $label = null): static
    {
        return new static($name, $label);
    }

    public function requiresMultipart(): bool
    {
        return true;
    }

    public function accept(string|array|null $types): static
    {
        if ($types === null || $types === '' || $types === []) {
            $this->acceptedTypes = [];

            return $this;
        }

        $types = is_string($types) ? explode(',', $types) : $types;
        $normalized = [];

        foreach ($types as $type) {
            if (! is_string($type)) {
                throw new InvalidArgumentException('FileUpload accept 只接受字串或字串陣列。');
            }

            $type = trim($type);

            if (! $this->isValidAcceptType($type)) {
                throw new InvalidArgumentException("FileUpload accept 類型不合法 [{$type}]。");
            }

            $normalized[strtolower($type)] = $type;
        }

        $this->acceptedTypes = array_values($normalized);

        return $this;
    }

    public function imageOnly(): static
    {
        return $this->accept('image/*');
    }

    public function multiple(bool|Closure $condition = true): static
    {
        $this->multiple = $condition;

        return $this;
    }

    public function capture(?string $facingMode = 'environment'): static
    {
        if ($facingMode !== null && ! in_array($facingMode, ['user', 'environment'], true)) {
            throw new InvalidArgumentException('FileUpload capture 只接受 user 或 environment。');
        }

        $this->capture = $facingMode;

        return $this;
    }

    public function maxFiles(?int $count): static
    {
        $this->assertPositive($count, 'maxFiles');
        $this->maxFiles = $count;

        return $this;
    }

    public function maxSize(?int $kilobytes): static
    {
        $this->assertPositive($kilobytes, 'maxSize');
        $this->maxSizeKilobytes = $kilobytes;

        return $this;
    }

    protected function defaultLiveEvent(): string
    {
        return 'change';
    }

    protected function viewData(): array
    {
        $multiple = (bool) $this->evaluate($this->multiple);

        return $this->fieldViewData() + [
            'acceptedTypes' => $this->acceptedTypes,
            'accept' => $this->acceptedTypes === [] ? null : implode(',', $this->acceptedTypes),
            'multiple' => $multiple,
            'capture' => $this->capture,
            'maxFiles' => $this->maxFiles,
            'maxSizeKilobytes' => $this->maxSizeKilobytes,
            'htmlName' => $multiple && ! str_ends_with($this->name, '[]') ? $this->name.'[]' : $this->name,
        ];
    }

    private function isValidAcceptType(string $type): bool
    {
        if ($type === '' || preg_match('/[\x00-\x20\x7F]/', $type)) {
            return false;
        }

        if (str_starts_with($type, '.')) {
            return (bool) preg_match('/^\.[A-Za-z0-9][A-Za-z0-9._+-]*$/', $type);
        }

        return (bool) preg_match(
            '/^[A-Za-z0-9!#$&^_.+-]+\/(?:\*|[A-Za-z0-9!#$&^_.+-]+)$/',
            $type,
        );
    }

    private function assertPositive(?int $value, string $setting): void
    {
        if ($value !== null && $value < 1) {
            throw new InvalidArgumentException("FileUpload {$setting} 必須是正整數。");
        }
    }
}
