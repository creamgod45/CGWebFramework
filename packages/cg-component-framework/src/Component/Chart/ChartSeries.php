<?php

namespace Cg\ComponentFramework\Component\Chart;

use Illuminate\Support\Traits\Macroable;
use InvalidArgumentException;

/**
 * Chart 的一條資料序列。純值物件：所有欄位在建構時驗證，
 * 輸出成 Chart 規格（data-chart）的 series 項目。
 */
final class ChartSeries
{
    use Macroable;

    public const TYPES = ['line', 'area', 'step', 'column', 'scatter'];

    public const LABEL_STYLES = ['plain', 'badge', 'pill'];

    private ?string $type = null;

    private int $axis = 1;

    private ?string $color = null;

    private bool $stacked = false;

    private bool $smooth = false;

    private bool $visible = true;

    private ?int $width = null;

    private bool $dashed = false;

    private ?string $tooltip = null;

    /** @var array{angle: int, style: string, minGap: int, format: ?string}|null */
    private ?array $labels = null;

    private function __construct(
        private readonly string $key,
        private readonly string $name,
    ) {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
            throw new InvalidArgumentException("ChartSeries key 只能是資料欄位識別字 [{$key}]。");
        }
    }

    public static function make(string $key, ?string $name = null): self
    {
        return new self($key, $name ?? $key);
    }

    public function key(): string
    {
        return $this->key;
    }

    /** 單條序列覆寫圖表型態，用來做折線＋柱狀混合圖。 */
    public function type(string $type): self
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('ChartSeries type 只接受 '.implode('、', self::TYPES).'。');
        }

        $this->type = $type;

        return $this;
    }

    /** 1 = 左側 Y1；2 = 右側 Y2（獨立刻度）。 */
    public function axis(int $axis): self
    {
        if (! in_array($axis, [1, 2], true)) {
            throw new InvalidArgumentException('ChartSeries axis 只能是 1 或 2。');
        }

        $this->axis = $axis;

        return $this;
    }

    public function y2(): self
    {
        return $this->axis(2);
    }

    public function color(string $color): self
    {
        $this->color = Chart::assertColor($color, 'ChartSeries color');

        return $this;
    }

    public function stacked(bool $condition = true): self
    {
        $this->stacked = $condition;

        return $this;
    }

    public function smooth(bool $condition = true): self
    {
        $this->smooth = $condition;

        return $this;
    }

    public function hidden(bool $condition = true): self
    {
        $this->visible = ! $condition;

        return $this;
    }

    public function lineWidth(int $width): self
    {
        if ($width < 1 || $width > 12) {
            throw new InvalidArgumentException('ChartSeries lineWidth 必須介於 1 到 12。');
        }

        $this->width = $width;

        return $this;
    }

    public function dashed(bool $condition = true): self
    {
        $this->dashed = $condition;

        return $this;
    }

    /** 自訂 tooltip 範本；中立佔位 {name} {category} {date} {value}，各驅動自行轉成原生語法。 */
    public function tooltip(string $template): self
    {
        $this->tooltip = $template;

        return $this;
    }

    /**
     * 資料點標籤。minGap 是相鄰標籤的最小像素間距，過密時自動減少顯示。
     *
     * @param  int  $angle  旋轉角度 -90..90
     * @param  string  $style  plain｜badge｜pill
     */
    public function labels(int $angle = 0, string $style = 'plain', int $minGap = 36, ?string $format = null): self
    {
        if ($angle < -90 || $angle > 90) {
            throw new InvalidArgumentException('ChartSeries labels angle 必須介於 -90 到 90。');
        }

        if (! in_array($style, self::LABEL_STYLES, true)) {
            throw new InvalidArgumentException('ChartSeries labels style 只接受 plain、badge、pill。');
        }

        if ($minGap < 0 || $minGap > 400) {
            throw new InvalidArgumentException('ChartSeries labels minGap 必須介於 0 到 400。');
        }

        $this->labels = compact('angle', 'style', 'minGap', 'format');

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'key' => $this->key,
            'name' => $this->name,
            'type' => $this->type,
            'axis' => $this->axis,
            'color' => $this->color,
            'stacked' => $this->stacked ?: null,
            'smooth' => $this->smooth ?: null,
            'visible' => $this->visible ? null : false,
            'width' => $this->width,
            'dashed' => $this->dashed ?: null,
            'tooltip' => $this->tooltip,
            'labels' => $this->labels,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
