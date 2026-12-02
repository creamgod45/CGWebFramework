<?php

namespace Cg\ComponentFramework\Component\Table\Columns;

use Cg\ComponentFramework\Component\Support\SafeUrl;
use Cg\ComponentFramework\Component\Table\Column;
use Closure;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * 預覽型：縮圖。state 是圖片 URL（或 URL 陣列）。
 *
 * ImageColumn::make('avatar_url', '頭像')->circular()->size('sm')
 * ImageColumn::make('photos', '照片')->limit(3)->preview()    // 點擊開新分頁看原圖
 *
 * 只接受相對網址與 http(s)；資料庫裡的 javascript:、data: 網址會被略過而不是輸出。
 */
class ImageColumn extends Column
{
    public const SIZES = ['xs' => 24, 'sm' => 32, 'md' => 48, 'lg' => 72];

    protected string $size = 'md';

    protected bool $circular = false;

    protected bool $preview = false;

    protected string|Closure|null $alt = null;

    protected ?int $stackLimit = null;

    protected ?Closure $urlResolver = null;

    public function size(string $size): static
    {
        if (! array_key_exists($size, self::SIZES)) {
            throw new InvalidArgumentException('ImageColumn size 只接受 '.implode('、', array_keys(self::SIZES)).'。');
        }

        $this->size = $size;

        return $this;
    }

    public function circular(bool $condition = true): static
    {
        $this->circular = $condition;

        return $this;
    }

    /** 包成連結，點擊在新分頁開啟原圖。 */
    public function preview(bool $condition = true): static
    {
        $this->preview = $condition;

        return $this;
    }

    /** @param string|Closure(mixed $record): string|null $alt */
    public function alt(string|Closure|null $alt): static
    {
        $this->alt = $alt;

        return $this;
    }

    /** 多張圖片時最多顯示幾張，其餘以「+N」表示。 */
    public function stackLimit(?int $limit): static
    {
        $this->stackLimit = $limit;

        return $this;
    }

    /** @param Closure(string $path, mixed $record): string|null $resolver 把儲存路徑轉成 URL，例如 Storage::url */
    public function urlUsing(?Closure $resolver): static
    {
        $this->urlResolver = $resolver;

        return $this;
    }

    protected function formatCellState(mixed $state, mixed $record, int|string $rowKey, int $rowIndex): mixed
    {
        $urls = array_values(array_filter(
            array_map(
                fn (mixed $url): ?string => is_string($url) && $url !== '' && $this->urlResolver !== null
                    ? ($this->urlResolver)($url, $record)
                    : (is_string($url) ? $url : null),
                is_iterable($state) ? [...$state] : [$state],
            ),
            static fn (?string $url): bool => $url !== null && $url !== '' && SafeUrl::media($url),
        ));

        if ($urls === []) {
            return null;
        }

        $alt = $this->alt instanceof Closure ? ($this->alt)($record) : ($this->alt ?? strip_tags((string) (is_string($label = $this->getLabel()) ? $label : '')));
        $pixels = self::SIZES[$this->size];
        $visible = $this->stackLimit === null ? $urls : array_slice($urls, 0, $this->stackLimit);
        $html = '';

        foreach ($visible as $url) {
            $image = '<img class="cg-table-image'.($this->circular ? ' cg-table-image--circular' : '').'" src="'.e($url).'" alt="'.e((string) $alt)
                .'" width="'.$pixels.'" height="'.$pixels.'" loading="lazy" decoding="async">';
            $html .= $this->preview
                ? '<a class="cg-table-image__link" href="'.e($url).'" target="_blank" rel="noopener noreferrer">'.$image.'</a>'
                : $image;
        }

        if (count($urls) > count($visible)) {
            $html .= '<span class="cg-table-image__more">+'.(count($urls) - count($visible)).'</span>';
        }

        return new HtmlString('<span class="cg-table-images">'.$html.'</span>');
    }
}
