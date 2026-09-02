<?php

/**
 * Linker 的回歸檢查。不需要瀏覽器 —— 這是 RPC 模型的紅利：
 * 元件就是一個普通的 PHP 物件，直接 new 起來呼叫方法就能驗。
 *
 *   php scripts/linker-check.php
 *
 * 手動工具，不可掛進自動測試或 agent workflow。它會讀寫目前設定的資料庫與
 * cache store；操作者必須先確認環境，並自行關閉 OTEL/RUM exporter。一般靜態
 * 稽核改用 `php artisan linker:list`，本機健康檢查用 `linker:list --health`。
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
 *   - 每個 data-linker-call 都同時落在 @linker 掛載點與 @renderObject 物件裡面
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
use Illuminate\Support\Facades\View;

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

/* 儲存位置 ----------------------------------------------------------- */

$store = config('linker.store');

printf(
    "  --    實例 store：%s（cache.default=%s）
",
    $store ?: '預設',
    config('cache.default')
);

// 設了獨立 store 就要真的解析得到，不然會安靜落回預設
if ($store) {
    try {
        Illuminate\Support\Facades\Cache::store($store)->put('linker:store-probe', 'ok', 10);
        check('獨立 store 可用', Illuminate\Support\Facades\Cache::store($store)->get('linker:store-probe') === 'ok');
        Illuminate\Support\Facades\Cache::store($store)->forget('linker:store-probe');
    } catch (Throwable $e) {
        check('獨立 store 可用', false, $e->getMessage());
    }
}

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

/* 建立 / 更新 / 刪除：完整走一輪 --------------------------------------- */

$email = 'linker-check-'.uniqid().'@example.com';

// 新增（伺服器狀態 editing = null）
$component->fillState(['editing' => null, 'keyword' => '']);
$response = $component->dispatch('save', [
    'name' => '檢查用客戶',
    'email' => $email,
    'phone' => '0900000000',
], $user->id);

check('save 新增成功', $response->ok, $response->message ?? '');

$created = Customer::where('email', $email)->first();
check('新增真的落地', $created !== null);
check('擁有權是伺服器指派的', $created?->user_id === $user->id);
check('save 之後 editing 歸零', $component->state()['editing'] === null);

$payload = $response->toArray();
check(
    'save 的 pipeline 含 toast / state.clear / 兩次重畫',
    count($payload['pipeline']) === 4
        && $payload['pipeline'][0]['fn'] === 'ui.toast'
        && $payload['pipeline'][1]['fn'] === 'state.clear',
    json_encode(array_column($payload['pipeline'], 'fn'))
);

// email 重複
$response = $component->dispatch('save', ['name' => '重複', 'email' => $email], $user->id);
check(
    'email 重複回 validation',
    ! $response->ok && $response->kind === LinkerResponse::KIND_VALIDATION && isset($response->errors['email'])
);

// 更新：走伺服器記住的 editing，前端沒送 id
if ($created) {
    $component->dispatch('edit', ['id' => $created->id], $user->id);
    check('edit 之後 editing 是這一筆', $component->state()['editing'] === $created->id);

    $response = $component->dispatch('save', [
        'name' => '改過的名字',
        'email' => $email,
    ], $user->id);

    $created->refresh();

    check('save 更新成功', $response->ok && $created->name === '改過的名字', $created->name);
    check('更新沒有另外建一筆', Customer::where('email', $email)->count() === 1);
}

// 頭像：別人上傳的 file id 要被擋下（claimUploadedFile 的 abort(403) → policy）
$foreignFile = \App\Models\File::where('user_id', '!=', $user->id)->first();

if ($foreignFile && $created) {
    $component->dispatch('edit', ['id' => $created->id], $user->id);
    $response = $component->dispatch('save', [
        'name' => '改頭像',
        'email' => $email,
        'avatar_file' => $foreignFile->id,
    ], $user->id);

    check(
        '別人的 file id 被擋下',
        ! $response->ok && $response->kind === LinkerResponse::KIND_POLICY,
        $response->kind ?? '?'
    );
} else {
    echo "  --    沒有別人的檔案，跳過頭像擁有權檢查
";
}

// 不存在的 file id 走 #[Validate] 的 exists 規則
if ($created) {
    $component->dispatch('edit', ['id' => $created->id], $user->id);
    $response = $component->dispatch('save', [
        'name' => '假檔案',
        'email' => $email,
        'avatar_file' => 999999999,
    ], $user->id);

    check(
        '不存在的 file id 回 validation',
        ! $response->ok && $response->kind === LinkerResponse::KIND_VALIDATION
    );
}

// 刪除
if ($created) {
    $component->fillState(['editing' => null, 'keyword' => '']);
    $response = $component->dispatch('remove', ['id' => $created->id], $user->id);

    check('remove 成功', $response->ok, $response->message ?? '');
    check('刪除真的落地', Customer::whereKey($created->id)->doesntExist());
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

/* 多組綁定：@linkerBind 的開發期把關 ---------------------------------- */

$bind = (string) \App\Support\Linker\LinkerAttributes::bind([
    ['on' => 'input', 'call' => 'preview', 'debounce' => 300, 'args' => 'keyword'],
    ['on' => 'blur', 'call' => 'commit', 'args' => 'form', 'confirm' => '確定送出？'],
]);

check('@linkerBind 產生 data-linker-bind', str_starts_with($bind, 'data-linker-bind="'));
check('綁定 JSON 有兩組', substr_count($bind, '&quot;call&quot;') === 2, $bind);
// 屬性值裡的雙引號一律變 &quot;，所以整段只剩下界定屬性的那兩個
check('屬性值有逃逸', substr_count($bind, '"') === 2, $bind);

$decoded = json_decode(html_entity_decode(
    substr($bind, strlen('data-linker-bind="'), -1),
    ENT_QUOTES
), true);

check('confirm 字串轉成 message', ($decoded[1]['confirm']['message'] ?? null) === '確定送出？');
check('debounce 保持整數', ($decoded[0]['debounce'] ?? null) === 300);

$rejects = [
    '認不得的 key' => [['call' => 'save', 'onn' => 'click']],
    '不合法的 call' => [['call' => 'save(); alert(1)']],
    '不合法的 on' => [['call' => 'save', 'on' => 'click onerror=1']],
    'debounce 不是整數' => [['call' => 'save', 'debounce' => '300']],
    '重複的同事件同方法' => [
        ['on' => 'click', 'call' => 'save'],
        ['on' => 'click', 'call' => 'save'],
    ],
    '空的綁定清單' => [],
];

foreach ($rejects as $label => $bad) {
    try {
        \App\Support\Linker\LinkerAttributes::bind($bad);
        check("{$label} 會被擋下", false, '沒有丟例外');
    } catch (InvalidArgumentException $e) {
        check("{$label} 會被擋下", true);
    }
}

// PHP 產生的屬性要有人讀：前端的掃描與規格解析對得上才算數
$linkerJs = file_get_contents(__DIR__.'/../resources/js/linker.js');

check('前端會掃 data-linker-bind', str_contains($linkerJs, '[data-linker-call], [data-linker-bind]'));
check('debounce timer 掛在元素上', str_contains($linkerJs, 'const pending = new WeakMap()'));
check('新觸發會清掉 pending', str_contains($linkerJs, 'cancelPending(element)'));
check('prevent 只預設給 click 與 submit', str_contains($linkerJs, "PREVENT_BY_DEFAULT = ['click', 'submit']"));

/* 模板邊界：每個觸發都要同時在掛載點與物件裡面 ------------------------ */

/*
 * 只驗**組合後**的頁面。form / results 單獨渲染時當然沒有掛載點 ——
 * 它們永遠是被插進 list 的容器裡，那才是實際存在的形狀。
 *
 * 這一段是實測撞出來的：物件原本只包了搜尋列，清單與表單的按鈕全在外面，
 * console 一次噴八行「不在任何 data-render-blade-object 裡面」。
 */
$composed = [
    'partials.customer.list' => [],
    'partials.customer.detail' => ['customer' => Customer::where('user_id', $user->id)->first()],
];

View::share('errors', new Illuminate\Support\ViewErrorBag);

foreach ($composed as $view => $data) {
    if (($data['customer'] ?? false) === null) {
        echo "  --    {$view} 沒有資料可渲染，跳過邊界檢查
";

        continue;
    }

    $html = View::make($view, $data)->render();

    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>');
    libxml_clear_errors();

    $orphans = 0;

    foreach ((new DOMXPath($dom))->query('//*[@data-linker-call or @data-linker-bind]') as $node) {
        $object = false;
        $mount = false;

        for ($p = $node; $p instanceof DOMElement; $p = $p->parentNode) {
            $object = $object || $p->hasAttribute('data-render-blade-object');
            $mount = $mount || $p->hasAttribute('data-linker');
        }

        $orphans += ($object && $mount) ? 0 : 1;
    }

    check("{$view} 的觸發都在邊界內", $orphans === 0, "{$orphans} 個在外面");
}

/* 清理 --------------------------------------------------------------- */

InstanceStore::forget($user->id, $component->instance);
check('實例可以清除', InstanceStore::read($user->id, $component->instance) === null);

echo "\n".($failed === 0 ? "全部通過\n" : "$failed 項失敗\n");

exit($failed === 0 ? 0 : 1);
