<?php

namespace App\Pages;

use App\Component\Greeting\Greeting;
use App\Component\StatusBadge\StatusBadge;
use Cg\ComponentFramework\Component\Accordion\Accordion;
use Cg\ComponentFramework\Component\Accordion\AccordionItem;
use Cg\ComponentFramework\Component\Alert\Alert;
use Cg\ComponentFramework\Component\Badge\Badge;
use Cg\ComponentFramework\Component\Button\Button;
use Cg\ComponentFramework\Component\Callout\Callout;
use Cg\ComponentFramework\Component\Card\Card;
use Cg\ComponentFramework\Component\Hero\Hero;
use Cg\ComponentFramework\Component\Modal\Modal;
use Cg\ComponentFramework\Component\Stack\Stack;
use Cg\ComponentFramework\Component\Table\Column;
use Cg\ComponentFramework\Component\Table\Table;
use Cg\ComponentFramework\Page\Page;
use Cg\ComponentFramework\Schema\Entries;

/**
 * 首頁：整頁都由 vendor/cg/component-framework 的元件組成。
 * 從這裡開始改；刪掉不需要的區塊即可得到真正的空白頁。
 */
final class HomePage
{
    public function make(): Page
    {
        $modal = Modal::make('welcome-modal', '元件已就緒')
            ->description('Modal 開關是純前端狀態，不會發出任何請求。')
            ->body(Card::make('下一步')->description('打開 app/Pages/HomePage.php 開始組你的頁面。'))
            ->footer([
                Button::make('關閉')->variant('ghost')->color('neutral')->closesModal('welcome-modal'),
            ]);

        return Page::make(config('app.name'))
            ->key('home')
            ->url('/')
            // 可關閉的 Alert、Accordion 等元件要讀寫前端狀態，授權範圍限定在這一頁
            ->renderObject('home-page', ['state:read', 'state:write'])
            ->schemas([
                Entries::make([
                    Hero::make('CG Component Framework')
                        ->eyebrow('空白專案 · cg/component-framework '.self::packageVersion())
                        ->description('Component → Schema → Page → Cluster。框架本體裝在 vendor/，專案只放你自己的頁面與擴充。')
                        ->headingLevel(1)
                        ->body(Stack::make([
                            Badge::make('Laravel '.app()->version())->color('info'),
                            StatusBadge::ready(),
                        ])->direction('row')->wrap()->gap('sm'))
                        ->actions([
                            $modal->openButton('試試 Modal'),
                        ]),

                    Greeting::make('開發者'),

                    Alert::make('框架檔案位於 vendor/cg/component-framework，請不要直接修改；覆寫方式見 README.md。')
                        ->title('如何覆寫')
                        ->dismissible(),

                    Stack::make([
                        Card::make('覆寫 View')
                            ->description('php artisan vendor:publish --tag=cg-component-views，改 resources/views/vendor/cg-component 底下的檔案。'),
                        Card::make('繼承類別')
                            ->description('App\\Component\\StatusBadge 繼承套件的 Badge，加上專案自己的預設。'),
                        Card::make('註冊新元件')
                            ->description('App\\Component\\Greeting 在 config/cg-components.php 的 extensions 註冊。'),
                    ])->gap('lg'),

                    Card::make('已註冊元件')
                        ->description('php artisan component:list 也能看到同一份清單')
                        ->body(
                            Table::make([
                                Column::make('id', 'ID'),
                                Column::make('label', '名稱'),
                                Column::make('package', '來源'),
                            ])
                                ->records(self::catalogRows())
                                ->rowKey('id')
                                ->label('已註冊元件')
                                ->striped()
                                ->compact(),
                        ),

                    Card::make('常見問題')->body(
                        Accordion::make([
                            AccordionItem::make('update', '怎麼更新框架？')
                                ->content('把新版套件放進 packages/cg-component-framework，再執行 composer update cg/component-framework。')
                                ->open(),
                            AccordionItem::make('vendor', '為什麼 vendor 也進了壓縮檔？')
                                ->content('讓拿到專案的人不必連網也能直接執行；composer install 依然可用，會從 packages/ 取回同一份套件。'),
                        ])->single()->label('常見問題'),
                    ),

                    Callout::make('這一頁只用到靜態元件，不需要 Linker 或 renderBlade。')->title('純伺服器渲染')->success(),

                    $modal,
                ])->key('home-entries'),
            ]);
    }

    /** @return list<array{id: string, label: string, package: string}> */
    private static function catalogRows(): array
    {
        $rows = [];

        foreach (app('cg.component-catalog')->all() as $definition) {
            $rows[] = [
                'id' => $definition->id(),
                'label' => $definition->label(),
                'package' => $definition->package(),
            ];
        }

        return $rows;
    }

    private static function packageVersion(): string
    {
        return \Composer\InstalledVersions::getPrettyVersion('cg/component-framework') ?? 'dev';
    }
}
