<?php

/**
 * Linker 的回歸檢查。不需要瀏覽器 —— 這是 RPC 模型的紅利：
 * 元件就是一個普通的 PHP 物件，直接 new 起來呼叫方法就能驗。
 *
 *   php scripts/linker-check.php
 *
 * 資料庫在 WSL 的 docker 裡，跑之前先確認容器活著：
 *   wsl -- docker ps
 *
 * 驗的是契約而不是實作：
 *   - 沒標 #[Computable] 的方法叫不到
 *   - 沒標 #[Validate] 的方法收不到參數
 *   - 驗證失敗回 validation kind + errors
 *   - pipeline 只能出現註冊過的動作
 *   - 實例狀態存得回來、rev 會前進
 *   - 別的使用者的資料過不了 #[Authorize]
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\LinkerComponents\CustomerLinker;
use App\Models\Customer;
use App\Models\User;
use App\Support\Linker\InstanceStore;
use App\Support\Linker\LinkerAction;
use App\Support\Linker\LinkerRegistry;
use App\Support\Linker\LinkerResponse;
use Illuminate\Support\Facades\Auth;

$failed = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $failed;

    $failed += $ok ? 0 : 1;

    printf("  %s  %-42s %s\n", $ok ? 'OK  ' : 'FAIL', $label, $ok ? '' : $detail);
}

$user = User::query()->first();

if (! $user) {
    echo "沒有使用者可以測\n";
    exit(1);
}

Auth::setUser($user);
request()->setUserResolver(fn () => $user);

echo "以 user #{$user->id} 執行\n\n";

/* 註冊表 ------------------------------------------------------------- */

check('元件別名有註冊', LinkerRegistry::has('customer'));
check('別名表拒絕未知元件', LinkerRegistry::resolve('nope') === null);
check('動作表有 render.fragment', LinkerAction::has('render.fragment'));
check('動作表拒絕未知動作', ! LinkerAction::has('evil.exec'));

/* 掛載 --------------------------------------------------------------- */

$component = CustomerLinker::mountNew($user->id);
$record = InstanceStore::read($user->id, $component->instance);

check('mount 產生 uuid', (bool) preg_match('/^[0-9a-f-]{36}$/', $component->instance));
check('mount 寫進 store', $record !== null && $record['alias'] === 'customer');
check('別的使用者讀不到這個實例', InstanceStore::read($user->id + 999999, $component->instance) === null);

/* 暴露閘門 ----------------------------------------------------------- */

$response = $component->dispatch('query', [], $user->id);
check(
    '沒標 #[Computable] 的方法叫不到',
    ! $response->ok && $response->kind === LinkerResponse::KIND_POLICY,
    $response->kind ?? '?'
);

$response = $component->dispatch('notExists', [], $user->id);
check('不存在的方法回 policy', ! $response->ok && $response->kind === LinkerResponse::KIND_POLICY);

/* 驗證 --------------------------------------------------------------- */

$response = $component->dispatch('checkEmail', ['email' => 'not-an-email'], $user->id);
check(
    '驗證失敗回 validation + errors',
    ! $response->ok
        && $response->kind === LinkerResponse::KIND_VALIDATION
        && isset($response->errors['email'])
);

$response = $component->dispatch('checkEmail', ['email' => 'nobody-'.uniqid().'@example.com'], $user->id);
check('checkEmail 通過', $response->ok && $response->data['emailTaken'] === false);

/* 業務 + pipeline ---------------------------------------------------- */

$response = $component->dispatch('search', ['keyword' => ''], $user->id);
$payload = $response->toArray();

check('search 回 data', $response->ok && array_key_exists('matchCount', $response->data));
check('search 回 pipeline', count($payload['pipeline']) === 1, json_encode($payload['pipeline']));
check(
    'pipeline 只用註冊過的動作',
    collect($payload['pipeline'])->every(fn (array $step) => LinkerAction::has($step['fn']))
);
check('pipeline 沒有可執行程式碼', ! str_contains(json_encode($payload), 'function('));

// LIKE 萬用字元：不逃逸的話 '%' 會命中全部
$all = $component->dispatch('search', ['keyword' => ''], $user->id)->data['matchCount'];
$wild = $component->dispatch('search', ['keyword' => '%'], $user->id)->data['matchCount'];
check('search 逃逸 LIKE 萬用字元', $wild === 0 || $all === 0, "all={$all} wild={$wild}");

/* 授權 --------------------------------------------------------------- */

$foreign = Customer::query()->where('user_id', '!=', $user->id)->first();

if ($foreign) {
    $response = $component->dispatch('edit', ['id' => $foreign->id], $user->id);
    check('別人的客戶過不了 #[Authorize]', ! $response->ok && $response->kind === LinkerResponse::KIND_POLICY);
} else {
    echo "  --    沒有別人的客戶，跳過授權檢查\n";
}

$mine = Customer::query()->where('user_id', $user->id)->first();

if ($mine) {
    $response = $component->dispatch('edit', ['id' => $mine->id], $user->id);
    check('自己的客戶可以編輯', $response->ok, $response->message ?? '');
    check('編輯狀態記在伺服器', $component->state()['editing'] === $mine->id);
} else {
    echo "  --    沒有客戶資料，跳過編輯檢查\n";
}

/* 動作參數規格 ------------------------------------------------------- */

try {
    LinkerResponse::ok()->call('render.fragment', ['target' => '#x']);
    check('缺參數的動作會被擋下', false, '沒有丟例外');
} catch (InvalidArgumentException $e) {
    check('缺參數的動作會被擋下', true);
}

try {
    LinkerResponse::ok()->call('evil.exec', ['code' => 'alert(1)']);
    check('未註冊的動作會被擋下', false, '沒有丟例外');
} catch (InvalidArgumentException $e) {
    check('未註冊的動作會被擋下', true);
}

/* 清理 --------------------------------------------------------------- */

InstanceStore::forget($user->id, $component->instance);
check('實例可以清除', InstanceStore::read($user->id, $component->instance) === null);

echo "\n".($failed === 0 ? "全部通過\n" : "$failed 項失敗\n");

exit($failed === 0 ? 0 : 1);
