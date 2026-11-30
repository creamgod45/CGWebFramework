<?php

namespace Cg\ComponentFramework\Component\Chart\Contracts;

/**
 * Chart 繪圖驅動的 PHP 端標準介面。
 *
 * 前端的對應物是 resources/js/chart/driver.js 的 ChartDriverDescriptor；兩邊用同一份
 * driver.json（name + capabilities）當單一事實來源，所以能力清單不會兩邊各寫一份而漂移。
 *
 * 驅動只負責三件事：宣告自己能做什麼、替自己的 driverOptions 補預設值、驗證規格。
 * 它不碰 HTML；渲染永遠是 Chart 元件加上 data-chart 屬性，圖表庫在瀏覽器端掛載。
 */
interface ChartDriver
{
    /** 小寫名稱，等於前端 registerChartDriver({ name }) 與 data-chart-driver 的值。 */
    public function name(): string;

    /** @return list<string> 例如 ['type:line', 'zoom', 'export:png']，名稱見 ChartCapabilities::KNOWN。 */
    public function capabilities(): array;

    /**
     * 驅動專屬選項的預設值（會與使用者的 driverOptions($name, …) 合併）。
     *
     * @return array<string, mixed>
     */
    public function defaults(): array;

    /**
     * 驅動專屬的規格檢查；回傳錯誤訊息清單，空陣列代表合格。通用規則由 Chart 自己檢查。
     *
     * @param  array<string, mixed>  $spec
     * @return list<string>
     */
    public function validate(array $spec): array;
}
