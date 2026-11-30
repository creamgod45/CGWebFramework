<?php

namespace Cg\ComponentFramework\Component\Catalog;

use Cg\ComponentFramework\Cluster\Cluster;
use Cg\ComponentFramework\Component\Alert\Alert;
use Cg\ComponentFramework\Component\Badge\Badge;
use Cg\ComponentFramework\Component\Button\Button;
use Cg\ComponentFramework\Component\Card\Card;
use Cg\ComponentFramework\Component\FieldSet\FieldSet;
use Cg\ComponentFramework\Component\Modal\Modal;
use Cg\ComponentFramework\Component\ProgressBar\ProgressBar;
use Cg\ComponentFramework\Component\SegmentedControl\SegmentedControl;
use Cg\ComponentFramework\Component\Select\Select;
use Cg\ComponentFramework\Component\Stack\Stack;
use Cg\ComponentFramework\Component\TextArea\TextArea;
use Cg\ComponentFramework\Component\TextInput\TextInput;
use Cg\ComponentFramework\Component\Toggle\Toggle;
use Cg\ComponentFramework\Page\Page;
use Cg\ComponentFramework\Schema\Entries;
use Cg\ComponentFramework\Schema\Form;

/** A real, executable Component → Schema → Page → Cluster integration example. */
final class ComponentShowcase
{
    public function __construct(private readonly ComponentCatalog $catalog) {}

    public function make(string $activePage = 'overview', string $baseUrl = '/component-catalog'): Cluster
    {
        return Cluster::make('CG Component Framework')
            ->key('component-framework')
            ->pages([
                $this->overviewPage($baseUrl),
                $this->fieldsPage($baseUrl),
                $this->interactionsPage($baseUrl),
                $this->catalogPage($baseUrl),
            ])
            ->activePage($activePage);
    }

    private function overviewPage(string $baseUrl): Page
    {
        return Page::make('架構總覽')
            ->key('overview')
            ->url($this->pageUrl($baseUrl, 'overview'))
            ->schemas([
                Entries::make([
                    Alert::make("Catalog 已顯式註冊 {$this->catalog->count()} 個公開元件。")
                        ->title('Component → Schema → Page → Cluster')
                        ->success(),
                    Card::make('成熟框架的組合邊界')
                        ->description('最小元件保持單一職責，上層集合只負責型別、排序與生命週期。')
                        ->body(Stack::make([
                            Badge::make('Component')->color('primary'),
                            Badge::make('Form / Actions / Entries')->color('info'),
                            Badge::make('Page')->color('warning'),
                            Badge::make('Cluster')->color('success'),
                        ])->direction('row')->wrap()->gap('sm')),
                    ProgressBar::make('公開元件註冊完整度')
                        ->value(100)
                        ->showLabel()
                        ->color('success'),
                ])->key('overview-entries'),
            ]);
    }

    private function fieldsPage(string $baseUrl): Page
    {
        return Page::make('表單組合')
            ->key('fields')
            ->url($this->pageUrl($baseUrl, 'fields'))
            ->schemas([
                Form::make([
                    FieldSet::make('專案設定', [
                        TextInput::make('project_name', '專案名稱')
                            ->placeholder('例如：Customer Portal')
                            ->required(),
                        Select::make('locale', '預設語系')
                            ->options(['zh-TW' => '繁體中文', 'en' => 'English'])
                            ->selected('zh-TW'),
                        SegmentedControl::make('density', '介面密度')
                            ->options(['comfortable' => '舒適', 'compact' => '緊湊'])
                            ->selected('comfortable')
                            ->block(),
                        Toggle::make('notifications', '啟用狀態通知')->checked(),
                        TextArea::make('notes', '備註')->rows(3),
                    ])->key('project-settings')
                        ->description('同一個 Form 可自由堆疊任意數量的 Field Component。')
                        ->columns(2),
                    Button::make('儲存設定')->type('button')->icon('check'),
                ])->key('showcase-form')->method('GET')->csrf(false),
            ]);
    }

    private function interactionsPage(string $baseUrl): Page
    {
        $modal = Modal::make('catalog-architecture', '互動仍是 opt-in')
            ->description('只有明確宣告的元件才會掛載客戶端 state、Linker 或 renderBlade。')
            ->body('靜態 Component 預設不建立伺服器 instance，也不產生額外請求。');

        return Page::make('動作與互動')
            ->key('interactions')
            ->url($this->pageUrl($baseUrl, 'interactions'))
            ->schemas([
                Entries::make([
                    Card::make('漸進增強互動')
                        ->description('Modal 開關使用原生按鈕與本地狀態。')
                        ->actions([$modal->openButton('查看互動邊界')->icon('info')]),
                    $modal,
                ])->key('interaction-entries'),
            ]);
    }

    private function catalogPage(string $baseUrl): Page
    {
        $cards = [];

        foreach ($this->catalog->grouped() as $category => $definitions) {
            $resolvedCategory = ComponentCategory::from($category);
            $badges = array_map(
                static fn (ComponentDefinition $definition): Badge => Badge::make($definition->label()),
                $definitions,
            );

            $cards[] = Card::make($resolvedCategory->label())
                ->description(count($definitions).' components · '.$category)
                ->body(Stack::make($badges)->direction('row')->wrap()->gap('sm'));
        }

        return Page::make('Component Catalog')
            ->key('catalog')
            ->url($this->pageUrl($baseUrl, 'catalog'))
            ->schemas([
                Entries::make($cards)->key('catalog-entries'),
            ]);
    }

    private function pageUrl(string $baseUrl, string $page): string
    {
        return $baseUrl.'?'.http_build_query(['page' => $page]);
    }
}
