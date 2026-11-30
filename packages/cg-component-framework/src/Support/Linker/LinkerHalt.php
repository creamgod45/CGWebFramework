<?php

namespace Cg\ComponentFramework\Support\Linker;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * LinkerComponent::dd() 丟的中斷訊號。
 *
 * 不用 exit：exit 之後 finally、middleware、session 存檔都不會跑。
 * 丟例外讓呼叫照正常路徑收尾，回 kind=debug；因為不是 ok，
 * stateful 的狀態不會存回、rev 也不會推進 —— 跟 dd 「到此為止」的語意一致。
 *
 * 在 dispatch() 裡被接住。萬一在 dispatch 外面（例如 stateful 的 booted()）
 * 丟出來，就由 render() 回同樣的 JSON。
 */
class LinkerHalt extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('dd()');
    }

    /** 不是錯誤，不進 log */
    public function report(): void {}

    public function render(): JsonResponse
    {
        return response()->json(LinkerResponse::halted()->toArray());
    }
}
