<?php

namespace Cg\ComponentFramework\Component\Chart\Drivers;

use Cg\ComponentFramework\Component\Chart\Contracts\ChartDriver;
use InvalidArgumentException;

/**
 * 以 driver.json 為單一事實來源的驅動基底。
 *
 * 自己寫驅動時繼承它、回傳 manifest 路徑（和前端 import 的同一份檔案）就夠了：
 *
 *   final class EChartsDriver extends ManifestDriver {
 *       protected function manifestPath(): string { return resource_path('js/chart/drivers/echarts/driver.json'); }
 *   }
 */
abstract class ManifestDriver implements ChartDriver
{
    /** @var array{name: string, capabilities: list<string>}|null */
    private ?array $manifest = null;

    abstract protected function manifestPath(): string;

    public function name(): string
    {
        return $this->manifest()['name'];
    }

    public function capabilities(): array
    {
        return $this->manifest()['capabilities'];
    }

    /** 預設選項來自 config('cg-components.chart.driver_options.{name}')。 */
    public function defaults(): array
    {
        return (array) config('cg-components.chart.driver_options.'.$this->name(), []);
    }

    public function validate(array $spec): array
    {
        return [];
    }

    /** @return array{name: string, capabilities: list<string>} */
    private function manifest(): array
    {
        if ($this->manifest !== null) {
            return $this->manifest;
        }

        $path = $this->manifestPath();
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        $capabilities = is_array($data) ? ($data['capabilities'] ?? null) : null;

        if (! is_array($data) || ! is_string($data['name'] ?? null) || ! is_array($capabilities)
            || ! array_is_list($capabilities) || array_filter($capabilities, 'is_string') !== $capabilities) {
            throw new InvalidArgumentException("Chart driver manifest 不合法：{$path}（需要 name 字串與 capabilities 字串清單）。");
        }

        return $this->manifest = ['name' => $data['name'], 'capabilities' => $capabilities] + $data;
    }
}
