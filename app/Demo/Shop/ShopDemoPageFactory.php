<?php

namespace App\Demo\Shop;

use App\Cluster\Cluster;
use App\Component\Alert\Alert;
use App\Component\Badge\Badge;
use App\Component\Breadcrumbs\BreadcrumbItem;
use App\Component\Breadcrumbs\Breadcrumbs;
use App\Component\Button\Button;
use App\Component\ButtonGroup\ButtonGroup;
use App\Component\Callout\Callout;
use App\Component\Card\Card;
use App\Component\Checkbox\Checkbox;
use App\Component\Component;
use App\Component\FieldSet\FieldSet;
use App\Component\Footer\Footer;
use App\Component\Header\Header;
use App\Component\Heading\Heading;
use App\Component\Hero\Hero;
use App\Component\Image\Image;
use App\Component\Link\Link;
use App\Component\Navigation\Navigation;
use App\Component\Navigation\NavigationItem;
use App\Component\ProgressIndicator\ProgressIndicator;
use App\Component\SegmentedControl\SegmentedControl;
use App\Component\Select\Select;
use App\Component\Stack\Stack;
use App\Component\Table\Column;
use App\Component\Table\Table;
use App\Component\TextArea\TextArea;
use App\Component\TextInput\TextInput;
use App\Http\Controllers\ShopDemoFragmentController;
use App\Page\Page;
use App\Schema\Entries;
use App\Schema\Form;

final class ShopDemoPageFactory
{
    public function __construct(private readonly ShopDemoCatalog $catalog) {}

    /** @param array<string, array<string, mixed>> $products */
    public function home(array $products, string $category, int $cartCount): Cluster
    {
        $categoryLinks = [];
        foreach ($this->catalog->categories() as $key => $label) {
            $url = $key === 'all' ? route('shop-demo.index') : route('shop-demo.index', ['category' => $key]);
            $categoryLinks[] = Link::make($label, $url)
                ->variant($category === $key ? 'solid' : 'ghost')
                ->color($category === $key ? 'primary' : 'neutral');
        }

        $cards = array_map(fn (array $product): Card => $this->productCard($product), $products);
        $page = Page::make('Luma Select 商品首頁')
            ->key('store')
            ->class('cg-shop-page')
            ->schemas([
                Entries::make([
                    $this->header('store', $cartCount),
                    Hero::make('為日常留下一點餘裕')
                        ->eyebrow('Luma Select · thoughtful objects')
                        ->description('我們挑選能長久使用、容易維修，也願意安靜待在生活裡的物件。全站滿 NT$ 3,000 免運。')
                        ->headingLevel(2)
                        ->size('lg')
                        ->tone('dark')
                        ->class('cg-shop-hero')
                        ->media(Image::make('/images/demo/aurora-lamp.svg', 'Luma Select 精選商品')->dimensions(960, 720)->eager())
                        ->actions([
                            Link::make('瀏覽全部商品', '#products')->size('lg')->icon('chevron-down', 'after'),
                            Link::make('查看購物車', route('shop-demo.cart'))->size('lg')->variant('outline')->color('neutral'),
                        ]),
                    Alert::make('Demo 商店使用 Session 保存購物車；結帳不會收取款項。')->title('安全的完整購物流程')->info(),
                    Heading::make($this->catalog->categoryLabel($category))
                        ->level(2)->size('2xl')->description(count($products).' 件精選商品')
                        ->attribute('id', 'products')->class('cg-shop-section-heading'),
                    ButtonGroup::make($categoryLinks)->label('商品分類')->class('cg-shop-categories'),
                    Stack::make($cards)->class('cg-shop-product-grid')->gap('lg'),
                    $this->footer(),
                ])->key('store-content'),
            ]);

        return $this->cluster($page);
    }

    /** @param array<string, mixed> $product */
    public function product(array $product, int $cartCount, bool $linkerEnabled = false): Cluster
    {
        $specRows = [];
        foreach ($product['specs'] as $name => $value) {
            $specRows[] = ['name' => $name, 'value' => $value];
        }

        $page = Page::make($product['name'])
            ->key('product')
            ->class('cg-shop-page')
            ->renderObject('shop-product-'.$product['slug'], ['render'])
            ->schemas([
                Entries::make([
                    $this->header('store', $cartCount),
                    $this->breadcrumbs([$product['name']]),
                    Hero::make($product['name'])
                        ->eyebrow($product['shortName'].' · '.$this->catalog->categoryLabel($product['category']))
                        ->description($product['story'])
                        ->headingLevel(2)->size('lg')->tone('muted')->class('cg-shop-product-hero')
                        ->body(Stack::make([
                            Badge::make($product['badge'])->color($product['tone']),
                            Badge::make('兩年保固')->color('success')->icon('check'),
                            Badge::make('30 天鑑賞')->color('info'),
                        ])->direction('row')->wrap()->gap('sm'))
                        ->media(Image::make($product['image'], $product['name'])->dimensions(960, 720)->eager()),
                ])->key('product-intro'),
                Form::make([
                    Heading::make($this->catalog->money($product['price']))
                        ->level(2)->size('2xl')->description('含稅價格；滿 NT$ 3,000 免運'),
                    Select::make('quantity', '數量')->options($this->quantities())->selected(1)->required(),
                    Button::make('加入購物車')->type('submit')->size('lg')->icon('check'),
                ])->key('add-'.$product['slug'])
                    ->action(route('shop-demo.cart.add', $product['slug']))
                    ->method('POST')->class('cg-shop-add-form'),
                Entries::make([
                    Stack::make([
                        Card::make('產品規格')->body(
                            Table::make([Column::make('name', '項目'), Column::make('value', '規格')])
                                ->records($specRows)->rowKey('name')->label($product['name'].'產品規格')->compact()->striped(),
                        ),
                        Card::make('購買保障')->description('安心試用，長久維修')->body(Stack::make([
                            Heading::make('30 天鑑賞期')->level(3)->size('md')->description('保持商品完整即可申請退貨。'),
                            Heading::make('兩年有限保固')->level(3)->size('md')->description('涵蓋功能性零件與製造瑕疵。'),
                            Heading::make('可維修設計')->level(3)->size('md')->description('保固後仍提供替換零件與維修服務。'),
                        ])->gap('lg')),
                    ])->class('cg-shop-detail-grid')->gap('lg'),
                ])->key('product-details'),
                Entries::make([
                    Heading::make('伺服器互動實驗室')->level(2)->size('2xl')
                        ->description('同一套元件 API，分別示範 Linker 的業務往返與 renderBlade 的 HTML 局部更新。'),
                ])->key('interaction-intro')->class('cg-shop-interaction-section'),
                $linkerEnabled
                    ? $this->linkerEstimator($product)
                    : Entries::make([
                        Card::make('Linker 即時庫存與配送')
                            ->description('Stateful RPC · server state · typed pipeline')
                            ->body(Callout::make('Linker instance 依登入使用者隔離。登入後回到這個商品頁，即可實際操作庫存與配送試算。')
                                ->title('Linker 需要登入身分')->info()
                                ->actions([Link::make('登入啟用 Linker', route('login'))->icon('chevron-right', 'after')])),
                    ])->key('linker-guest')->class('cg-shop-interaction-section'),
                Entries::make([
                    Card::make('renderBlade 情境推薦')
                        ->description('Server-rendered HTML · allowlisted controller · fragment replacement')
                        ->body(Stack::make([
                            Heading::make('你現在想改善哪一段日常？')->level(3)->size('lg')
                                ->description('切換情境時只替換下方推薦區，頁面、購物車與選項狀態都不會重載。'),
                            ButtonGroup::make([
                                Button::make('專注工作')->variant('outline')
                                    ->renderBlade(ShopDemoFragmentController::class, params: ['current' => $product['slug'], 'intent' => 'focus'], target: '#shop-recommendations-'.$product['slug']),
                                Button::make('放鬆生活')->variant('outline')->color('info')
                                    ->renderBlade(ShopDemoFragmentController::class, params: ['current' => $product['slug'], 'intent' => 'unwind'], target: '#shop-recommendations-'.$product['slug']),
                                Button::make('給我驚喜')->variant('ghost')->color('neutral')
                                    ->renderBlade(ShopDemoFragmentController::class, params: ['current' => $product['slug'], 'intent' => 'discover'], target: '#shop-recommendations-'.$product['slug']),
                            ])->label('推薦情境'),
                            Stack::make($this->recommendationComponents($product['slug'], 'focus'))
                                ->attribute('id', 'shop-recommendations-'.$product['slug'])
                                ->class('cg-shop-recommendation-target')->gap('lg'),
                        ])->gap('lg'))
                        ->class('cg-shop-render-card'),
                    $this->footer(),
                ])->key('render-blade-demo')->class('cg-shop-interaction-section'),
            ]);

        return $this->cluster($page);
    }

    /**
     * 建立 renderBlade 初次輸出與局部回應共用的元件集合。
     *
     * @return array<int, Component>
     */
    public function recommendationComponents(string $currentSlug, string $intent): array
    {
        $category = match ($intent) {
            'focus' => 'work',
            'unwind' => 'living',
            default => 'all',
        };
        $labels = [
            'focus' => ['專注工作', '俐落、安靜，適合進入專注節奏的搭配。'],
            'unwind' => ['放鬆生活', '讓休息、閱讀與移動更舒服的日常物件。'],
            'discover' => ['靈感探索', '跨分類挑選，也許會遇見原本沒想到的組合。'],
        ];

        $preferred = array_filter(
            $this->catalog->all($category),
            static fn (array $candidate): bool => $candidate['slug'] !== $currentSlug,
        );
        $fallback = array_filter(
            $this->catalog->all(),
            static fn (array $candidate): bool => $candidate['slug'] !== $currentSlug,
        );
        $products = array_slice($preferred + $fallback, 0, 3, true);

        return [
            Heading::make($labels[$intent][0] ?? $labels['discover'][0])
                ->level(3)->size('lg')->description($labels[$intent][1] ?? $labels['discover'][1]),
            Stack::make(array_map(fn (array $candidate): Card => $this->productCard($candidate), $products))
                ->class('cg-shop-recommendation-grid')->gap('lg'),
        ];
    }

    /** @param array<string, mixed> $product */
    private function linkerEstimator(array $product): Form
    {
        return Form::make([
            Card::make('Linker 即時庫存與配送')
                ->description('Stateful RPC · server state · validation · typed pipeline')
                ->body(Stack::make([
                    Select::make('delivery_zone', '配送區域')->options([
                        'north' => '北部', 'central' => '中部', 'south' => '南部', 'east' => '東部', 'islands' => '離島',
                    ])->selected('north')->state('delivery_zone')->required(),
                    Select::make('stock_quantity', '試算數量')->options($this->quantities())
                        ->selected(1)->state('stock_quantity')->required(),
                    Button::make('向 Linker 查詢')->linkerCall('estimate', 'form')->icon('check'),
                    Stack::make([
                        Heading::make('選擇配送區域與數量後開始試算')->level(3)->size('md')
                            ->attribute('data-state-text', 'inventoryMessage'),
                        Heading::make('結果由伺服器驗證後寫回此物件的 state scope')->level(4)->size('sm')
                            ->attribute('data-state-text', 'deliveryMessage'),
                    ])->class('cg-shop-linker-result')->gap('sm'),
                ])->gap('lg')),
        ])->key('shop-linker-'.$product['slug'])
            ->linker('shopDemo', ['slug' => $product['slug'], 'name' => $product['name'], 'stock' => $product['stock']])
            ->renderObject('shop-linker-'.$product['slug'], ['state:read', 'state:write'])
            ->attribute('data-state-init', json_encode([
                'delivery_zone' => 'north',
                'stock_quantity' => '1',
                'inventoryMessage' => '選擇配送區域與數量後開始試算',
                'deliveryMessage' => '結果由伺服器驗證後寫回此物件的 state scope',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
            ->class('cg-shop-linker-form cg-shop-interaction-section');
    }

    public function cart(ShopDemoCart $cart): Cluster
    {
        $schemas = [Entries::make([
            $this->header('cart', $cart->count()),
            $this->breadcrumbs(['購物車']),
            Hero::make('你的購物車')->eyebrow('Shopping bag')->description('調整數量，確認後前往安全的 Demo 結帳流程。')->headingLevel(2)->size('sm')->tone('muted'),
            $this->notice(),
        ])->key('cart-intro')];

        if ($cart->isEmpty()) {
            $schemas[] = Entries::make([
                Callout::make('購物車裡還沒有商品。從精選系列挑一件喜歡的物件吧。')->title('購物車是空的')->info()
                    ->actions([Link::make('開始逛逛', route('shop-demo.index'))->icon('chevron-right', 'after')]),
                $this->footer(),
            ])->key('empty-cart');
        } else {
            foreach ($cart->items() as $item) {
                $schemas[] = Form::make([
                    Card::make($item['name'])
                        ->image($item['image'])->description($item['description'])
                        ->body(Heading::make($this->catalog->money($item['lineTotal']))
                            ->level(3)->size('lg')->description($this->catalog->money($item['price']).' × '.$item['quantity'])),
                    Select::make('quantity', '數量')->options($this->quantities())->selected($item['quantity']),
                    ButtonGroup::make([
                        Button::make('更新數量')->name('action')->value('update')->type('submit')->variant('outline'),
                        Button::make('移除')->name('action')->value('remove')->type('submit')->color('danger')->variant('ghost'),
                    ])->label($item['name'].'購物車操作'),
                ])->key('cart-'.$item['slug'])
                    ->action(route('shop-demo.cart.update', $item['slug']))
                    ->method('POST')->class('cg-shop-cart-line');
            }

            $schemas[] = Entries::make([
                $this->summary($cart, true),
                $this->footer(),
            ])->key('cart-summary');
        }

        $page = Page::make('購物車')->key('cart')->class('cg-shop-page')->schemas($schemas);

        return $this->cluster($page);
    }

    public function checkout(ShopDemoCart $cart): Cluster
    {
        $page = Page::make('結帳')->key('checkout')->class('cg-shop-page')->schemas([
            Entries::make([
                $this->header('checkout', $cart->count()),
                $this->breadcrumbs(['購物車' => route('shop-demo.cart'), '結帳']),
                Hero::make('完成訂購資料')->eyebrow('Secure demo checkout')->description('這是完整驗證流程，但不會要求或保存真實信用卡資料。')->headingLevel(2)->size('sm')->tone('primary'),
                ProgressIndicator::make('結帳進度')->value(66)->showValue()->size('lg')->class('cg-shop-checkout-progress'),
            ])->key('checkout-intro'),
            Form::make([
                FieldSet::make('收件資訊', [
                    TextInput::make('name', '姓名')->autocomplete('name')->required()->maxLength(80),
                    TextInput::make('email', 'Email')->type('email')->autocomplete('email')->required()->maxLength(120),
                    TextInput::make('phone', '手機號碼')->type('tel')->autocomplete('tel')->required()->maxLength(30),
                    TextArea::make('address', '配送地址')->rows(3)->required()->maxLength(200),
                ])->key('shipping-address')->columns(2)->description('僅用於這次 Demo request 的欄位驗證。'),
                FieldSet::make('配送與付款', [
                    SegmentedControl::make('delivery', '配送方式')->options(['home' => '宅配到府', 'store' => '超商取貨'])->selected('home')->block(),
                    Select::make('payment', '付款方式')->options(['demo-card' => 'Demo 信用卡（不輸入卡號）', 'cash' => '到店付款'])->selected('demo-card')->required(),
                    Checkbox::make('terms', '我了解這是展示網站，不會產生真實交易')->required()->uncheckedValue(null),
                ])->key('payment-method')->columns(2),
                Button::make('送出 Demo 訂單 · '.$this->catalog->money($cart->total()))->type('submit')->size('lg')->icon('check'),
            ])->key('checkout-form')->action(route('shop-demo.place-order'))->method('POST')->class('cg-shop-checkout-form'),
            Entries::make([$this->summary($cart, false), $this->footer()])->key('checkout-summary'),
        ]);

        return $this->cluster($page);
    }

    /** @param array<string, mixed> $order */
    public function complete(array $order): Cluster
    {
        $rows = array_map(fn (array $item): array => [
            'name' => $item['name'], 'quantity' => $item['quantity'], 'total' => $this->catalog->money($item['lineTotal']),
        ], $order['items']);

        $page = Page::make('訂單完成')->key('complete')->class('cg-shop-page')->schemas([
            Entries::make([
                $this->header('complete', 0),
                Hero::make('謝謝你的 Demo 訂購')
                    ->eyebrow($order['number'])->description('流程已完成，購物車也已清空；沒有款項、Email 或配送資料送往外部服務。')
                    ->headingLevel(2)->size('md')->tone('dark')->align('center')
                    ->actions([Link::make('繼續購物', route('shop-demo.index'))->size('lg')->icon('chevron-right', 'after')]),
                Alert::make('訂單狀態：Demo 完成')->title('流程驗證成功')->success(),
                Card::make('訂單摘要 · '.$this->catalog->money($order['total']))
                    ->description('訂單編號 '.$order['number'])
                    ->body(Table::make([
                        Column::make('name', '商品'), Column::make('quantity', '數量')->align('center'), Column::make('total', '小計')->align('end'),
                    ])->records($rows)->rowKey('name')->label('完成訂單商品')->striped()),
                $this->footer(),
            ])->key('complete-content'),
        ]);

        return $this->cluster($page);
    }

    /** @param array<string, mixed> $product */
    private function productCard(array $product): Card
    {
        return Card::make($product['name'])->url(route('shop-demo.product', $product['slug']))
            ->image($product['image'])->description($product['description'])->color($product['tone'])
            ->body(Stack::make([
                Badge::make($product['badge'])->color($product['tone']),
                Heading::make($this->catalog->money($product['price']))->level(3)->size('lg')->description('含稅價格'),
            ])->gap('md'))
            ->actions([Link::make('查看商品', route('shop-demo.product', $product['slug']))->icon('chevron-right', 'after')]);
    }

    private function summary(ShopDemoCart $cart, bool $checkout): Card
    {
        $shipping = $cart->shipping() === 0 ? '免運' : $this->catalog->money($cart->shipping());

        return Card::make('訂單摘要')->description($cart->count().' 件商品')
            ->body(Stack::make([
                Heading::make('商品小計 · '.$this->catalog->money($cart->subtotal()))->level(3)->size('md'),
                Heading::make('運費 · '.$shipping)->level(3)->size('md'),
                Heading::make('總計 · '.$this->catalog->money($cart->total()))->level(2)->size('xl'),
            ])->gap('sm'))
            ->actions($checkout ? [Link::make('前往結帳', route('shop-demo.checkout'))->size('lg')->icon('chevron-right', 'after')] : [])
            ->class('cg-shop-summary');
    }

    private function header(string $active, int $cartCount): Header
    {
        return Header::make('LUMA / SELECT')->brand('LUMA / SELECT', route('shop-demo.index'))
            ->content([Navigation::make([
                NavigationItem::make('store', '商品')->url(route('shop-demo.index'))->current($active === 'store'),
                NavigationItem::make('work', '工作')->url(route('shop-demo.index', ['category' => 'work'])),
                NavigationItem::make('living', '生活')->url(route('shop-demo.index', ['category' => 'living'])),
                NavigationItem::make('cart', '購物車')->url(route('shop-demo.cart'))->badge((string) $cartCount)->current($active === 'cart'),
            ])->key('shop-navigation')->orientation('horizontal')->label('商店導覽')])
            ->actions([Link::make('購物車 · '.$cartCount, route('shop-demo.cart'))->variant('outline')->color('neutral')])->sticky();
    }

    /** @param array<int|string, string> $items */
    private function breadcrumbs(array $items): Breadcrumbs
    {
        $crumbs = [BreadcrumbItem::make('store', '商店')->url(route('shop-demo.index'))];
        foreach ($items as $key => $value) {
            $isLast = $value === array_values($items)[array_key_last(array_values($items))];
            $crumb = BreadcrumbItem::make('crumb-'.count($crumbs), is_string($key) ? $key : $value);
            $crumbs[] = $isLast ? $crumb->current() : $crumb->url($value);
        }

        return Breadcrumbs::make($crumbs)->label('購物流程階層');
    }

    private function footer(): Footer
    {
        return Footer::make('© 2026 Luma Select · 完整購物流程 Demo')
            ->columns([
                Heading::make('安心選物')->level(3)->size('md')->description('所有商品皆提供 30 天鑑賞與清楚的維修政策。'),
                Heading::make('滿額免運')->level(3)->size('md')->description('單筆滿 NT$ 3,000 享全台免運。'),
                Heading::make('Demo 邊界')->level(3)->size('md')->description('購物車只在 Session；不付款、不寄信、不出貨。'),
            ])->actions([
                Link::make('全部商品', route('shop-demo.index'))->variant('ghost')->color('neutral'),
                Link::make('購物車', route('shop-demo.cart'))->variant('outline'),
            ])->variant('dark');
    }

    private function notice(): ?Alert
    {
        $message = session('shop_demo.notice');

        return is_string($message) ? Alert::make($message)->title('購物車已更新')->success() : null;
    }

    /** @return array<int, string> */
    private function quantities(): array
    {
        return array_combine(range(1, 10), array_map(static fn (int $quantity): string => (string) $quantity, range(1, 10)));
    }

    private function cluster(Page $page): Cluster
    {
        return Cluster::make('Luma Select 商店')->key('luma-shop')->class('cg-shop-cluster')->pages([$page])->activePage((string) $page->key());
    }
}
