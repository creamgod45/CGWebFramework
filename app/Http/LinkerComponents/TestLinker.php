<?php

namespace App\Http\LinkerComponents;

use App\Attributes\Linker\Authorize;
use App\Attributes\Linker\Computable;
use App\Attributes\Linker\Validate;
use App\Http\Controllers\TestSpec1Controller;
use App\Support\Linker\LinkerResponse;
use Illuminate\Support\Number;

/**
 * test 的業務方法。
 *
 * 三條規則，違反了症狀都是「功能不會動」而不是「安全漏洞」：
 *
 *   1. 沒標 #[Computable] 的方法**前端叫不到**
 *   2. 沒標 #[Validate] 的方法**收不到任何參數**（$args 會是空陣列）
 *   3. 這一支不回 HTML、不碰 DOM —— 要換一塊畫面就回 render.fragment
 *
 * 別名已經註冊在 LinkerServiceProvider。模板這樣掛：
 *
 *   <div @linker('test') @renderObject('testPanel', ['render', 'state:read', 'state:write'])>
 *       <button data-linker-call="example" data-linker-args="keyword">送出</button>
 *   </div>
 */
class TestLinker extends LinkerComponent
{
    public static string $alias = 'test';

    /**
     * 第一次掛載（伺服器渲染頁面時）。在這裡準備初始狀態。
     *
     * 狀態只在伺服器，前端拿到的只有一個不透明的 instance id ——
     * 但它**撐不過重新整理**（uuid 隨 DOM 一起丟掉）。要續填請寫資料庫，
     * 見 docs/Linker/decision-wizard-state.md。
     */
    public function mount(array $params = []): void {}

    #[Authorize('example')]
    #[Computable]
    #[Validate(['keyword' => 'nullable|string|max:64'])]
    public function example(array $args): LinkerResponse
    {
        $this->set('keyword', $args['keyword'] ?? '');

        // data 會寫進呼叫端所在 @renderObject 的命名空間，由 data-state-* 自己上畫。
        // 要換 HTML 就串一個具名動作，動作清單在 LinkerServiceProvider
        return $this->ok(['keyword' => $this->get('keyword')])
            ->then('ui.test', ['level' => 'success', 'message' => '收到 '.$this->get('keyword')]);
    }

    #[Authorize('pow')]
    #[Computable]
    #[Validate(['number' => 'nullable'])]
    public function pow(array $args): LinkerResponse
    {
        $number = $args['number'] ?? null;

        return $this->ok([
            'number' => $number,
            'output' => Number::currency((float) $number),
        ]);
    }

    #[Authorize('loadTestSpec1')]
    #[Computable]
    #[Validate(['keyword' => 'nullable|string|max:64'])]
    public function loadTestSpec1(array $args): LinkerResponse
    {
        return $this->ok($args)
            ->then('render.fragment', [
                'target' => '#load-form',
                'name' => TestSpec1Controller::class,
                'params' => [],
            ]);
    }
}
