<?php

namespace App\Http\LinkerComponents;

use App\Attributes\Linker\Computable;
use App\Attributes\Linker\Validate;
use App\Http\Controllers\TableDemoController;
use App\Support\Linker\LinkerResponse;

/**
 * /table-demo 的 Stateful 版表格：表格狀態存在伺服器的 Linker instance。
 *
 * 和 Stateless 版用同一張表、同一個 navigate 入口，差別在伺服器記得：
 * - 目前的表格狀態：refresh() 不必帶任何參數就能依原狀態重畫
 * - 走過的每一步：back() 回到上一個狀態，前端不需要自己保存歷史
 *
 * 狀態只活在這個 instance：重新整理頁面會建立新的 instance，回到預設狀態。
 */
final class TableDemoStatefulLinker extends LinkerComponent
{
    public static string $alias = 'tableDemoStateful';

    /** 最多記住幾步，避免 instance 無限長大。 */
    private const HISTORY_LIMIT = 20;

    public function mount(array $params = []): void
    {
        $this->set('query', '')->set('history', []);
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
        $current = (string) $this->get('query', '');

        if ($query !== $current) {
            $history = [...(array) $this->get('history', []), $current];
            $this->set('history', array_slice($history, -self::HISTORY_LIMIT))->set('query', $query);
        }

        return $this->render();
    }

    #[Computable]
    public function back(array $args = []): LinkerResponse
    {
        $history = (array) $this->get('history', []);

        if ($history === []) {
            return $this->render()->then('ui.toast', ['level' => 'warning', 'message' => '已經是第一步了。']);
        }

        $this->set('query', (string) array_pop($history))->set('history', $history);

        return $this->render();
    }

    #[Computable]
    public function reset(array $args = []): LinkerResponse
    {
        return $this->navigate(['query' => '']);
    }

    /** 不帶參數：伺服器依自己記得的狀態重畫。 */
    #[Computable]
    public function refresh(array $args = []): LinkerResponse
    {
        return $this->render()->then('ui.toast', ['level' => 'success', 'message' => '已依伺服器記住的狀態重新載入。']);
    }

    private function render(): LinkerResponse
    {
        $query = (string) $this->get('query', '');
        $steps = count((array) $this->get('history', []));

        return $this->ok([
            'statefulQuery' => $query === '' ? '（預設狀態）' : urldecode($query),
            'statefulSteps' => $steps,
            'statefulCanGoBack' => $steps > 0,
        ])->call('render.fragment', TableDemoController::fragment('stateful', $query) + ['fresh' => true]);
    }
}
