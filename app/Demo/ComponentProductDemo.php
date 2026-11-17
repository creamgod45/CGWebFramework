<?php

namespace App\Demo;

use App\Cluster\Cluster;
use App\Component\Accordion\Accordion;
use App\Component\Accordion\AccordionItem;
use App\Component\Alert\Alert;
use App\Component\Badge\Badge;
use App\Component\Breadcrumbs\BreadcrumbItem;
use App\Component\Breadcrumbs\Breadcrumbs;
use App\Component\Button\Button;
use App\Component\Callout\Callout;
use App\Component\Card\Card;
use App\Component\FieldSet\FieldSet;
use App\Component\Footer\Footer;
use App\Component\Header\Header;
use App\Component\Heading\Heading;
use App\Component\Hero\Hero;
use App\Component\Image\Image;
use App\Component\Link\Link;
use App\Component\Modal\Modal;
use App\Component\Navigation\Navigation;
use App\Component\Navigation\NavigationItem;
use App\Component\Quote\Quote;
use App\Component\SegmentedControl\SegmentedControl;
use App\Component\Select\Select;
use App\Component\Stack\Stack;
use App\Component\Table\Column;
use App\Component\Table\Table;
use App\Component\TextArea\TextArea;
use App\Component\Toggle\Toggle;
use App\Page\Page;
use App\Schema\Entries;
use App\Schema\Form;

/** A product-shaped demo built entirely from the composable UI graph. */
final class ComponentProductDemo
{
    public function make(string $activePage = 'overview', string $baseUrl = '/component-product-demo'): Cluster
    {
        return Cluster::make('Luma Studio 商品導覽')
            ->key('luma-product')
            ->class('cg-product-cluster')
            ->pages([
                $this->overviewPage($baseUrl),
                $this->detailsPage($baseUrl),
                $this->buyPage($baseUrl),
            ])
            ->activePage($activePage);
    }

    private function overviewPage(string $baseUrl): Page
    {
        $purchaseModal = Modal::make('aurora-quick-buy', 'Aurora 已加入選購清單')
            ->description('這是展示互動，不會建立訂單或寫入資料庫。')
            ->body([
                Alert::make('曜石黑・單燈組，預估 2 個工作天內出貨。')
                    ->title('選購項目已保留')
                    ->success(),
                Card::make('NT$ 6,980')
                    ->description('含兩年保固與全台免運')
                    ->body(Badge::make('Demo only')->color('info')),
            ])
            ->footer([
                Button::make('繼續瀏覽')->variant('ghost')->color('neutral')->closesModal('aurora-quick-buy'),
                Link::make('前往配置', $this->pageUrl($baseUrl, 'buy'))->icon('chevron-right', 'after'),
            ]);

        return Page::make('Aurora 智慧光域燈')
            ->key('overview')
            ->url($this->pageUrl($baseUrl, 'overview'))
            ->class('cg-product-page')
            ->renderObject('aurora-product-overview', ['state:read', 'state:write'])
            ->schemas([
                Entries::make([
                    $this->header('overview', $baseUrl),
                    $this->breadcrumbs('產品總覽'),
                    Hero::make('讓光，跟著你的生活改變')
                        ->eyebrow('Aurora Light 01 · 2026 新品')
                        ->description('從專注工作到深夜閱讀，Aurora 以環境感測和柔和的全光譜照明，自動找到剛好的亮度與色溫。')
                        ->headingLevel(2)
                        ->size('lg')
                        ->tone('dark')
                        ->class('cg-product-hero')
                        ->body(Stack::make([
                            Badge::make('全光譜 CRI 98')->color('success')->icon('check'),
                            Badge::make('Matter 智慧家庭')->color('info'),
                            Badge::make('兩年保固')->color('warning'),
                        ])->direction('row')->wrap()->gap('sm'))
                        ->media(
                            Image::make('/images/demo/aurora-lamp.svg', 'Aurora 曜石黑智慧光域燈')
                                ->dimensions(960, 720)
                                ->fit('cover')
                                ->eager(),
                        )
                        ->actions([
                            $purchaseModal->openButton('快速選購 · NT$ 6,980')->size('lg')->icon('check'),
                            Link::make('查看完整規格', $this->pageUrl($baseUrl, 'details'))
                                ->size('lg')
                                ->variant('outline')
                                ->color('neutral'),
                        ]),
                    Alert::make('本週下單享全台免運，並附贈磁吸式桌面理線器。')
                        ->key('shipping-offer')
                        ->title('限時預購禮遇')
                        ->icon('info')
                        ->dismissible(),
                    Stack::make([
                        $this->featureCard('01', '自然光演算法', '每分鐘讀取環境光，平順調整亮度與色溫，不讓變化打斷專注。', 'success'),
                        $this->featureCard('02', '零眩光結構', '深藏式光源與微稜鏡導光板，讓桌面明亮、眼睛看不到刺眼光點。', 'info'),
                        $this->featureCard('03', '一盞燈，多種節奏', '旋鈕快速切換專注、閱讀、放鬆三種場景，也能在手機上自訂。', 'warning'),
                    ])->class('cg-product-feature-grid')->gap('lg'),
                    Quote::make('它不是房間裡最搶眼的東西，卻讓每件東西都變得更好看。')
                        ->author('Mina Chen，空間設計師')
                        ->source('Luma Field Notes')
                        ->size('lg')
                        ->align('center'),
                    $purchaseModal,
                    $this->footer($baseUrl),
                ])->key('product-overview'),
            ]);
    }

    private function detailsPage(string $baseUrl): Page
    {
        $specifications = [
            ['item' => '光源', 'value' => '全光譜 LED・CRI 98・RG0 無藍光危害'],
            ['item' => '亮度', 'value' => '120–1,100 lm，無段調光'],
            ['item' => '色溫', 'value' => '2,200K–6,500K'],
            ['item' => '連線', 'value' => 'Matter over Wi-Fi・Bluetooth 5.3'],
            ['item' => '尺寸', 'value' => '底座 18 cm・燈臂最高 72 cm'],
            ['item' => '功耗', 'value' => '最高 18W・待機低於 0.5W'],
        ];

        return Page::make('規格與設計')
            ->key('details')
            ->url($this->pageUrl($baseUrl, 'details'))
            ->class('cg-product-page')
            ->schemas([
                Entries::make([
                    $this->header('details', $baseUrl),
                    $this->breadcrumbs('規格與設計'),
                    Hero::make('精準工程，藏在安靜的輪廓裡')
                        ->eyebrow('Design details')
                        ->description('鋁合金一體成形燈臂、可替換光源模組，以及歷經 20,000 次測試的無段轉軸。')
                        ->headingLevel(2)
                        ->size('sm')
                        ->tone('muted'),
                    Stack::make([
                        Card::make('核心規格')
                            ->description('Aurora Light 01 技術資料')
                            ->body(
                                Table::make([
                                    Column::make('item', '項目'),
                                    Column::make('value', '規格'),
                                ])
                                    ->records($specifications)
                                    ->rowKey('item')
                                    ->label('Aurora 技術規格')
                                    ->striped()
                                    ->compact(),
                            ),
                        Card::make('常見問題')
                            ->description('從安裝到日常使用')
                            ->body(
                                Accordion::make([
                                    AccordionItem::make('setup', '需要專業安裝嗎？')
                                        ->content('不需要。插上電源後即可使用旋鈕控制；連接 App 僅用於進階場景與韌體更新。')
                                        ->open(),
                                    AccordionItem::make('matter', '可以接入現有智慧家庭嗎？')
                                        ->content('支援 Matter，可加入 Apple Home、Google Home 及其他相容平台。'),
                                    AccordionItem::make('repair', '光源模組可以維修嗎？')
                                        ->content('可以。燈頭採模組化設計，保固後仍可單獨更換，不必淘汰整盞燈。'),
                                ])->single()->label('Aurora 常見問題'),
                            ),
                    ])->class('cg-product-detail-grid')->gap('lg'),
                    Callout::make('包裝不使用保麗龍，紙材通過 FSC 認證；鋁件可拆解回收。')
                        ->title('為更長的產品生命週期設計')
                        ->success(),
                    $this->footer($baseUrl),
                ])->key('product-details'),
            ]);
    }

    private function buyPage(string $baseUrl): Page
    {
        $confirmation = Modal::make('aurora-cart', '配置完成')
            ->description('購物袋功能尚未連接，此視窗用來展示 Action 與 Modal 的組合。')
            ->body(
                Card::make('Aurora Light 01 · NT$ 6,980')
                    ->description('實際產品中，這裡可接 Linker 執行庫存確認與購物袋更新。')
                    ->color('success'),
            )
            ->footer([
                Button::make('返回調整')->variant('ghost')->color('neutral')->closesModal('aurora-cart'),
                Button::make('完成')->closesModal('aurora-cart'),
            ]);

        return Page::make('選購 Aurora')
            ->key('buy')
            ->url($this->pageUrl($baseUrl, 'buy'))
            ->class('cg-product-page')
            ->renderObject('aurora-product-buy', ['state:read', 'state:write'])
            ->schemas([
                Entries::make([
                    $this->header('buy', $baseUrl),
                    $this->breadcrumbs('選購配置'),
                    Hero::make('打造你的 Aurora')
                        ->eyebrow('Configure yours')
                        ->description('選擇顏色、套裝與服務。所有欄位都是可重用的 Field Component。')
                        ->headingLevel(2)
                        ->size('sm')
                        ->tone('primary'),
                ])->key('buy-intro'),
                Form::make([
                    FieldSet::make('外觀與套裝', [
                        SegmentedControl::make('finish', '燈具顏色')
                            ->options([
                                'obsidian' => '曜石黑',
                                'moon' => '月岩白',
                                'forest' => '森林綠',
                            ])
                            ->selected('obsidian')
                            ->block(),
                        Select::make('bundle', '選擇套裝')
                            ->options([
                                'solo' => '單燈組 · NT$ 6,980',
                                'focus' => '專注組（含桌墊）· NT$ 7,680',
                                'duo' => '雙燈組 · NT$ 12,980',
                            ])
                            ->selected('solo'),
                        Toggle::make('warranty', '加購三年延長保固 · NT$ 890')
                            ->helperText('涵蓋光源、轉軸與電源模組。')
                            ->color('success'),
                        Toggle::make('gift_wrap', '使用送禮包裝')
                            ->helperText('使用無塑膠包材，附上一張空白卡片。'),
                        TextArea::make('note', '給收件人的話')
                            ->placeholder('最多 120 字，會印在隨附卡片上。')
                            ->rows(3)
                            ->maxLength(120),
                    ])->key('aurora-options')
                        ->description('價格會在真正接上 Linker 後依選項即時更新。')
                        ->columns(2),
                    Button::make('加入購物袋 · NT$ 6,980')
                        ->type('button')
                        ->size('lg')
                        ->icon('check')
                        ->opensModal('aurora-cart'),
                ])->key('aurora-purchase-form')->method('GET')->csrf(false)->class('cg-product-purchase-form'),
                Entries::make([
                    Alert::make('這是前端展示流程，不會收集、送出或保存你填寫的內容。')
                        ->title('Demo 安全邊界')
                        ->info(),
                    $confirmation,
                    $this->footer($baseUrl),
                ])->key('buy-outro'),
            ]);
    }

    private function header(string $activePage, string $baseUrl): Header
    {
        return Header::make('LUMA / STUDIO')
            ->brand('LUMA / STUDIO', $this->pageUrl($baseUrl, 'overview'))
            ->content([
                Navigation::make([
                    NavigationItem::make('overview', '產品')->url($this->pageUrl($baseUrl, 'overview'))->current($activePage === 'overview'),
                    NavigationItem::make('details', '規格')->url($this->pageUrl($baseUrl, 'details'))->current($activePage === 'details'),
                    NavigationItem::make('buy', '選購')->url($this->pageUrl($baseUrl, 'buy'))->current($activePage === 'buy'),
                ])->key('product-navigation')->orientation('horizontal')->label('商品導覽'),
            ])
            ->actions([
                Link::make('NT$ 6,980', $this->pageUrl($baseUrl, 'buy'))->variant('ghost')->color('neutral'),
            ])
            ->sticky();
    }

    private function breadcrumbs(string $current): Breadcrumbs
    {
        return Breadcrumbs::make([
            BreadcrumbItem::make('home', '首頁')->url('/'),
            BreadcrumbItem::make('lighting', '燈具')->url('#lighting'),
            BreadcrumbItem::make('current', $current)->current(),
        ])->label('商品階層');
    }

    private function featureCard(string $number, string $title, string $description, string $color): Card
    {
        return Card::make($title)
            ->description($description)
            ->body(Badge::make($number)->color($color)->size('lg'))
            ->color($color);
    }

    private function footer(string $baseUrl): Footer
    {
        return Footer::make('© 2026 Luma Studio · Component Framework Demo')
            ->columns([
                Heading::make('Luma Studio')->level(3)->size('md')->description('為長時間生活與工作設計的光。'),
                Heading::make('免運與試用')->level(3)->size('md')->description('全台免運，收到商品後 30 天內可申請退貨。'),
                Heading::make('產品支援')->level(3)->size('md')->description('兩年有限保固，模組化零件可維修與替換。'),
            ])
            ->actions([
                Link::make('產品規格', $this->pageUrl($baseUrl, 'details'))->variant('ghost')->color('neutral'),
                Link::make('開始選購', $this->pageUrl($baseUrl, 'buy'))->variant('outline'),
            ])
            ->variant('dark');
    }

    private function pageUrl(string $baseUrl, string $page): string
    {
        return $baseUrl.'?'.http_build_query(['page' => $page]);
    }
}
