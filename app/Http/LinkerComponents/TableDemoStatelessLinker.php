<?php

namespace App\Http\LinkerComponents;

use App\Attributes\Linker\Computable;
use App\Attributes\Linker\Validate;
use App\Http\Controllers\TableDemoController;
use App\Support\Linker\LinkerMode;
use App\Support\Linker\LinkerResponse;

/**
 * /table-demo 的 Stateless 版表格：伺服器不記任何狀態。
 *
 * 表格（Table::linkerNavigation('navigate')）每次排序、篩選、換頁都把完整的目標狀態
 * 當作 query 送來，這裡只負責驗證長度，再請 renderBlade 依同一份 query 重畫表格。
 * 同一個掛載點可以同時發多個呼叫，重新整理頁面就回到預設狀態。
 */
final class TableDemoStatelessLinker extends LinkerComponent
{
    public static string $alias = 'tableDemoStateless';

    public static function mode(): LinkerMode
    {
        return LinkerMode::Stateless;
    }

    /** @return array<int, string> */
    public function allowsRefererUrls(): array
    {
        return ['table-demo'];
    }

    #[Computable]
    #[Validate(['query' => ['nullable', 'string', 'max:'.TableDemoController::MAX_QUERY_LENGTH]])]
    public function navigate(array $args): LinkerResponse
    {
        $query = (string) ($args['query'] ?? '');

        return $this->ok(['statelessQuery' => $query === '' ? '（預設狀態）' : urldecode($query)])
            ->call('render.fragment', TableDemoController::fragment('stateless', $query));
    }
}
