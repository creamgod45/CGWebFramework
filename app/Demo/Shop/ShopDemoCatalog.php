<?php

namespace App\Demo\Shop;

final class ShopDemoCatalog
{
    /** @var array<string, string> */
    private const CATEGORIES = [
        'all' => '全部商品',
        'lighting' => '光與空間',
        'work' => '工作日常',
        'living' => '生活選物',
    ];

    /** @var array<string, array<string, mixed>> */
    private const PRODUCTS = [
        'aurora-lamp' => [
            'name' => 'Aurora 智慧光域燈', 'shortName' => 'Aurora Light 01',
            'category' => 'lighting', 'price' => 6980, 'stock' => 8, 'image' => '/images/demo/aurora-lamp.svg',
            'description' => '全光譜環境感測桌燈，自動找到剛好的亮度與色溫。',
            'story' => '從專注工作到深夜閱讀，Aurora 以零眩光結構和全光譜 LED，讓每一段生活都留在舒服的光裡。',
            'badge' => '2026 新品', 'tone' => 'primary',
            'specs' => ['CRI' => '98', '亮度' => '120–1,100 lm', '色溫' => '2,200K–6,500K', '連線' => 'Matter over Wi-Fi'],
        ],
        'orbit-speaker' => [
            'name' => 'Orbit 360 空間音響', 'shortName' => 'Orbit Speaker',
            'category' => 'living', 'price' => 4280, 'stock' => 5, 'image' => '/images/demo/orbit-speaker.svg',
            'description' => '小巧的 360° 聲場，讓音樂自然融入房間。',
            'story' => 'Orbit 以向上反射結構創造均勻聲場，不必尋找皇帝位；旋鈕保留直覺操作，也支援多房間同步。',
            'badge' => '免運', 'tone' => 'info',
            'specs' => ['輸出' => '40W', '連線' => 'Wi-Fi 6 / Bluetooth 5.3', '續航' => '18 小時', '防護' => 'IPX4'],
        ],
        'arc-keyboard' => [
            'name' => 'Arc 75 模組鍵盤', 'shortName' => 'Arc Keyboard',
            'category' => 'work', 'price' => 3680, 'stock' => 12, 'image' => '/images/demo/arc-keyboard.svg',
            'description' => '低調 75% 配列、熱插拔軸體與三裝置切換。',
            'story' => 'Arc 把每日輸入需要的手感、聲音與可靠性收進俐落鋁框。所有易耗零件皆可替換，不讓鍵盤成為一次性產品。',
            'badge' => '熱銷', 'tone' => 'success',
            'specs' => ['配列' => '75% / 84 鍵', '軸體' => '五腳熱插拔', '連線' => 'USB-C / 2.4G / Bluetooth', '續航' => '最長 120 小時'],
        ],
        'tide-bottle' => [
            'name' => 'Tide 真空隨行瓶', 'shortName' => 'Tide Bottle',
            'category' => 'living', 'price' => 1280, 'stock' => 24, 'image' => '/images/demo/tide-bottle.svg',
            'description' => '陶瓷塗層內膽，不讓咖啡留下金屬味。',
            'story' => '一只適合通勤，也適合放在桌上的隨行瓶。寬口容易清潔，模組化上蓋可單獨替換。',
            'badge' => '四色可選', 'tone' => 'warning',
            'specs' => ['容量' => '520 ml', '保溫' => '6 小時', '保冷' => '12 小時', '重量' => '286 g'],
        ],
        'nook-chair' => [
            'name' => 'Nook 閱讀休閒椅', 'shortName' => 'Nook Chair',
            'category' => 'living', 'price' => 12800, 'stock' => 2, 'image' => '/images/demo/nook-chair.svg',
            'description' => '包覆但不笨重，為小空間留一個舒服角落。',
            'story' => 'Nook 用高回彈泡棉和微後仰椅背支撐長時間閱讀，椅套能拆洗，實木椅腳也可獨立維修。',
            'badge' => '預購', 'tone' => 'primary',
            'specs' => ['尺寸' => 'W72 × D78 × H76 cm', '材質' => 'FSC 白蠟木 / 再生織物', '承重' => '120 kg', '保固' => '3 年'],
        ],
        'pulse-clock' => [
            'name' => 'Pulse 日光節律鐘', 'shortName' => 'Pulse Clock',
            'category' => 'work', 'price' => 2480, 'stock' => 7, 'image' => '/images/demo/pulse-clock.svg',
            'description' => '用柔和光線與震動開始一天，不再被鈴聲驚醒。',
            'story' => 'Pulse 依設定時間提前模擬日出，搭配觸覺震動底座；夜間螢幕會完全熄滅，保留安靜睡眠環境。',
            'badge' => '新品', 'tone' => 'info',
            'specs' => ['日出模擬' => '10–45 分鐘', '鬧鐘' => '光線 / 震動 / 自然音', '備援' => '8 小時', '連線' => 'Bluetooth 5.3'],
        ],
    ];

    /** @return array<string, string> */
    public function categories(): array
    {
        return self::CATEGORIES;
    }

    /** @return array<string, array<string, mixed>> */
    public function all(?string $category = null): array
    {
        $products = [];
        foreach (self::PRODUCTS as $slug => $product) {
            if ($category !== null && $category !== 'all' && $product['category'] !== $category) {
                continue;
            }
            $products[$slug] = ['slug' => $slug] + $product;
        }

        return $products;
    }

    /** @return array<string, mixed>|null */
    public function find(string $slug): ?array
    {
        $product = self::PRODUCTS[$slug] ?? null;

        return $product === null ? null : ['slug' => $slug] + $product;
    }

    public function hasCategory(string $category): bool
    {
        return array_key_exists($category, self::CATEGORIES);
    }

    public function categoryLabel(string $category): string
    {
        return self::CATEGORIES[$category] ?? self::CATEGORIES['all'];
    }

    public function money(int $amount): string
    {
        return 'NT$ '.number_format($amount);
    }
}
