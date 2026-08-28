<?php

/**
 * 問題單的回歸檢查。不需要瀏覽器。
 *
 *   docker exec filament-test-case php scripts/issue-check.php
 *
 * 驗的是設計承諾，不是實作細節：
 *   - 狀態機在伺服器：使用者送不合法的轉移會被擋
 *   - 兩個元件的暴露面不重疊：使用者端叫不到管理端的方法
 *   - 批次動作對每一張單重新過 policy，擋下來算「跳過」不是整批失敗
 *   - 客戶欄位不能掛到別人的客戶（寫入型 IDOR）
 *   - 附件只收自己上傳的 file id
 *   - 每次改動都留下編輯紀錄，而且只記真的變了的欄位
 *   - 模板的觸發都落在 @linker 掛載點與 @renderObject 物件內
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Enums\IssueStatus;
use App\Http\LinkerComponents\IssueAdminLinker;
use App\Http\LinkerComponents\IssueLinker;
use App\Models\Customer;
use App\Models\Issue;
use App\Models\User;
use App\Support\Issue\IssueService;
use App\Support\Linker\LinkerAction;
use App\Support\Linker\LinkerRegistry;
use App\Support\Linker\LinkerResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;

$failed = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $failed;

    $failed += $ok ? 0 : 1;

    printf("  %s  %-46s %s\n", $ok ? 'OK  ' : 'FAIL', $label, $ok ? '' : $detail);
}

$user = User::query()->first();

if (! $user) {
    echo "沒有使用者可以測\n";
    exit(1);
}

Auth::setUser($user);
request()->setUserResolver(fn () => $user);
View::share('errors', new ViewErrorBag);

echo "以 user #{$user->id} 執行\n\n";

$service = app(IssueService::class);
$created = [];

/* 註冊表 ------------------------------------------------------------- */

check('使用者端元件有註冊', LinkerRegistry::has('issue'));
check('管理端元件有註冊', LinkerRegistry::has('issueAdmin'));

/* 建單 --------------------------------------------------------------- */

$linker = IssueLinker::mountNew($user->id);

$response = $linker->dispatch('save', [
    'subject' => '檢查用問題單',
    'description' => "第一行\n第二行",
    'product' => 'core',
    'category' => 'bug',
    'customer_id' => null,
    'files' => '',
], $user->id);

check('save 開單成功', $response->ok, $response->message ?? '');

$issue = Issue::where('subject', '檢查用問題單')->latest('id')->first();
$created[] = $issue?->id;

check('單號有產生', $issue !== null && str_starts_with($issue->code, 'ISS-'), $issue?->code ?? '');
check('開單者是伺服器指派的', $issue?->user_id === $user->id);
check('初始狀態是待處理', $issue?->status === IssueStatus::Open);
check('建單留下編輯紀錄', $issue?->revisions()->count() === 1);

/* 驗證與 IDOR -------------------------------------------------------- */

$response = $linker->dispatch('save', [
    'subject' => '壞產品',
    'description' => 'x',
    'product' => 'not-a-product',
    'category' => 'bug',
    'files' => '',
], $user->id);

check(
    '不合法的產品被擋下',
    ! $response->ok && $response->kind === LinkerResponse::KIND_VALIDATION && isset($response->errors['product'])
);

$foreignCustomer = Customer::where('user_id', '!=', $user->id)->first();

if ($foreignCustomer) {
    $response = $linker->dispatch('save', [
        'subject' => '別人的客戶',
        'description' => 'x',
        'product' => 'core',
        'category' => 'bug',
        'customer_id' => $foreignCustomer->id,
        'files' => '',
    ], $user->id);

    check(
        '掛不到別人的客戶（寫入型 IDOR）',
        ! $response->ok && isset($response->errors['customer_id'])
    );
} else {
    echo "  --    沒有別人的客戶，跳過 IDOR 檢查\n";
}

/* 附件 --------------------------------------------------------------- */

$myFile = App\Models\File::where('user_id', $user->id)->first();
$foreignFile = App\Models\File::where('user_id', '!=', $user->id)->first();

if ($myFile) {
    $linker->dispatch('edit', ['id' => $issue->id], $user->id);
    $linker->dispatch('save', [
        'subject' => $issue->subject,
        'description' => $issue->description,
        'product' => $issue->product->value,
        'category' => $issue->category->value,
        'customer_id' => null,
        // 陣列形式（FileDrop 多檔會送 files[]，前端收成陣列）
        'files' => [$myFile->id],
    ], $user->id);

    $issue->refresh();
    check('附件掛得上（陣列形式）', $issue->files()->whereKey($myFile->id)->exists());

    // 字串形式（單檔或舊寫法）
    $linker->dispatch('edit', ['id' => $issue->id], $user->id);
    $linker->dispatch('save', [
        'subject' => $issue->subject,
        'description' => $issue->description,
        'product' => $issue->product->value,
        'category' => $issue->category->value,
        'customer_id' => null,
        'files' => (string) $myFile->id,
    ], $user->id);

    check('附件掛得上（字串形式）', $issue->files()->whereKey($myFile->id)->exists());

    // 只帶檔名沒有網址的話，使用者看得到附件卻打不開 —— 這是實測回報的
    $issue->load('files', 'revisions.user', 'customer', 'handler', 'assignees');
    $detail = View::make('partials.issue.detail', ['issue' => $issue])->render();

    check('明細有附件的下載網址', str_contains($detail, $myFile->url ?? '###'), '只有檔名沒有連結');
    check('明細有附件檔名', str_contains($detail, e($myFile->original_name)));
} else {
    echo "  --    沒有自己的檔案，跳過附件檢查
";
}

if ($foreignFile) {
    $linker->dispatch('edit', ['id' => $issue->id], $user->id);
    $linker->dispatch('save', [
        'subject' => $issue->subject,
        'description' => $issue->description,
        'product' => $issue->product->value,
        'category' => $issue->category->value,
        'customer_id' => null,
        'files' => [$foreignFile->id],
    ], $user->id);

    $issue->refresh();
    check('別人的檔案掛不上', ! $issue->files()->whereKey($foreignFile->id)->exists());
} else {
    echo "  --    沒有別人的檔案，跳過附件擁有權檢查
";
}

/* 編輯紀錄只記真的變了的 --------------------------------------------- */

$linker->dispatch('edit', ['id' => $issue->id], $user->id);

$before = $issue->revisions()->count();
$linker->dispatch('save', [
    'subject' => $issue->subject,
    'description' => $issue->description,
    'product' => $issue->product->value,
    'category' => $issue->category->value,
    'customer_id' => null,
    'files' => '',
], $user->id);

check('沒有改動就不寫紀錄', $issue->revisions()->count() === $before, '多寫了紀錄');

$linker->dispatch('edit', ['id' => $issue->id], $user->id);
$linker->dispatch('save', [
    'subject' => '改過的主旨',
    'description' => $issue->description,
    'product' => $issue->product->value,
    'category' => $issue->category->value,
    'customer_id' => null,
    'files' => '',
], $user->id);

$issue->refresh();
$latest = $issue->revisions()->first();

check('有改動就寫紀錄', $issue->revisions()->count() === $before + 1);
check('紀錄含新舊值', isset($latest->changes['subject']['from'], $latest->changes['subject']['to']));
check('紀錄留下改動者姓名快照', $latest->user_name === $user->name);

/* 往返訊息 ------------------------------------------------------------ */

$response = $linker->dispatch('reply', ['id' => $issue->id, 'body' => '開單者的回覆'], $user->id);
check('開單者可以回覆', $response->ok, $response->message ?? '');
check('回覆真的落地', $issue->comments()->where('body', '開單者的回覆')->exists());

// 開單者不是處理端，不該能寫內部備註
$response = $linker->dispatch('reply', [
    'id' => $issue->id,
    'body' => '偷寫的內部備註',
    'internal' => true,
], $user->id);

$issue->refresh();
$reporterIsHandler = $issue->handler_id === $user->id;

if ($reporterIsHandler) {
    echo "  --    這張單的開單者同時是處理者，跳過內部備註權限檢查
";
} else {
    check(
        '開單者寫不了內部備註',
        ! $response->ok && $response->kind === LinkerResponse::KIND_POLICY,
        $response->kind ?? '?'
    );
    check('偷寫的內部備註沒有落地', ! $issue->comments()->where('internal', true)->exists());
}

// 過濾在查詢層：看不到內部備註的人查出來就是沒有
app(IssueService::class)->comment($issue, $user, '處理端的內部備註', internal: true);

$visibleToReporter = $issue->comments()->visibleTo(false)->count();
$visibleToHandler = $issue->comments()->visibleTo(true)->count();

check('內部備註對開單者不可見', $visibleToHandler === $visibleToReporter + 1, "{$visibleToReporter} vs {$visibleToHandler}");

/* 狀態機在伺服器 ------------------------------------------------------ */

check(
    '待處理不能直接關單（開單者視角）',
    ! $issue->canTransitionTo(IssueStatus::Closed, asHandler: false)
);
check(
    '處理者可以把待處理改成處理中',
    $issue->canTransitionTo(IssueStatus::InProgress, asHandler: true)
);

$response = $linker->dispatch('changeStatus', ['id' => $issue->id, 'status' => 'closed'], $user->id);
check(
    '使用者端硬送 closed 被擋下',
    ! $response->ok && $response->kind === LinkerResponse::KIND_SERVICE,
    $response->kind ?? '?'
);

/* 處理者與接手者 ------------------------------------------------------ */

$service->assignHandler($issue, $user, $user);
$issue->refresh();

check('指派後狀態自動推進到處理中', $issue->status === IssueStatus::InProgress);
check('處理者被記進接手者', $issue->assignees()->whereKey($user->id)->exists());

$other = User::where('id', '!=', $user->id)->first();

if ($other) {
    $service->assignHandler($issue, $user, $other);
    $issue->refresh();

    check('轉單後前一個處理者仍在接手者裡', $issue->assignees()->whereKey($user->id)->exists());
    check('新處理者也在接手者裡', $issue->assignees()->whereKey($other->id)->exists());
} else {
    echo "  --    只有一個使用者，跳過轉單檢查\n";
}

/* 暴露面 ------------------------------------------------------------- */

$response = $linker->dispatch('bulkDelete', ['ids' => [$issue->id]], $user->id);
check(
    '使用者端叫不到管理端的方法',
    ! $response->ok && $response->kind === LinkerResponse::KIND_POLICY
);

$response = $linker->dispatch('query', [], $user->id);
check('沒標 #[Computable] 的方法叫不到', ! $response->ok);

/* 管理端 ------------------------------------------------------------- */

$wasAdmin = $user->can('viewAdmin', Issue::class);

echo '  --    這個使用者'.($wasAdmin ? '是' : '不是')."管理員\n";

if (! $wasAdmin) {
    // 暫時加進白名單，管理端那一段才驗得到。
    // 只改記憶體裡的 config，不動 .env
    config(['issue.admin_ids' => [$user->id]]);
    echo "  --    暫時授予管理員以驗證管理端\n";
}

$admin = IssueAdminLinker::mountNew($user->id);
$isAdmin = $user->can('viewAdmin', Issue::class);

check('config 白名單可以授予管理員', $isAdmin);

$response = $admin->dispatch('filter', ['keyword' => '', 'status' => '', 'product' => '', 'handler' => ''], $user->id);

if ($isAdmin) {
    check('管理端 filter 可用', $response->ok, $response->message ?? '');

    $payload = $response->toArray();
    check(
        'filter 回重畫資料列的動作',
        count($payload['pipeline']) === 1 && $payload['pipeline'][0]['fn'] === 'render.fragment'
    );
    check(
        'pipeline 只用註冊過的動作',
        collect($payload['pipeline'])->every(fn (array $s) => LinkerAction::has($s['fn']))
    );

    // 排序欄位白名單：亂送的欄位要落回預設，不能塞進 orderBy
    $admin->dispatch('sort', ['by' => 'password'], $user->id);
    check('排序欄位有白名單', $admin->state()['sort']['by'] === 'updated_at', $admin->state()['sort']['by']);

    // 指派時不送 user（下拉選「尚未指派」）。#[Validate] 的 nullable 代表
    // 「可以不送」，validated() 不會補上缺席的 key —— 直接讀就是 undefined。
    // 這是實測回報的錯誤，補一條盯著
    $response = $admin->dispatch('assign', ['id' => $issue->id], $user->id);
    check('指派時缺 user 參數不會炸', $response->ok, $response->message ?? '');

    $issue->refresh();
    check('缺 user 等於收回處理者', $issue->handler_id === null);

    $response = $admin->dispatch('assign', ['id' => $issue->id, 'user' => $user->id], $user->id);
    $issue->refresh();
    check('指派帶 user 會生效', $response->ok && $issue->handler_id === $user->id);

    $response = $admin->dispatch('bulkStatus', ['ids' => [$issue->id], 'status' => 'resolved'], $user->id);
    $issue->refresh();

    check('批次改狀態可用', $response->ok && $issue->status === IssueStatus::Resolved, $issue->status->value);
    check(
        '批次動作完成後清掉勾選',
        collect($response->toArray()['pipeline'])->contains(fn (array $s) => $s['fn'] === 'state.clear')
    );
} else {
    check('非管理員拿不到管理端資料', ! $response->ok && $response->kind === LinkerResponse::KIND_POLICY);
}

// 收回權限，確認 policy 真的是靠這個判斷（而不是別的地方漏放行）
config(['issue.admin_ids' => []]);

$response = $admin->dispatch('filter', ['keyword' => '', 'status' => '', 'product' => '', 'handler' => ''], $user->id);
check(
    '收回權限後管理端立刻被擋',
    ! $response->ok && $response->kind === LinkerResponse::KIND_POLICY,
    $response->kind ?? '?'
);

if (! $wasAdmin) {
    config(['issue.admin_ids' => [$user->id]]);
}

/* 表單的客戶下拉 ------------------------------------------------------ */

/*
 * 建立模式的表單是由列表頁 @include 進去的，編輯模式走
 * renderCallSafely(mode=form)。客戶清單只由 controller 傳的話，前者會拿到
 * 空集合而且不會報錯（$customers ?? collect() 靜靜吞掉）—— 實測回報的。
 */
$myCustomer = Customer::where('user_id', $user->id)->first();

if ($myCustomer) {
    $listHtml = View::make('partials.issue.list')->render();
    $formHtml = View::make('partials.issue.form', ['issue' => null])->render();

    check('建立模式的客戶下拉有選項', str_contains($listHtml, e($myCustomer->name)), '下拉是空的');
    check('表單單獨渲染時也有客戶選項', str_contains($formHtml, e($myCustomer->name)));
} else {
    echo "  --    沒有客戶資料，跳過客戶下拉檢查
";
}

/* 選單入口只給管理員 -------------------------------------------------- */

/*
 * 管理端不是靠 MenuViewComposer::childrenOf() 自動掃出來的 —— 那支不看
 * 權限。這裡驗的是「非管理員的選單裡不該出現管理入口」，而不是
 * 「點進去會被擋」：後者是最後一道，前者是不該讓人看到功能存在。
 */
$menuHtml = function () {
    return View::make('components.layout.menu-bar')->render();
};

config(['issue.admin_ids' => []]);
check('非管理員的選單沒有管理入口', ! str_contains($menuHtml(), 'admin/issue'));

config(['issue.admin_ids' => [$user->id]]);
check('管理員的選單有管理入口', str_contains($menuHtml(), 'admin/issue'));

/* 模板邊界 ----------------------------------------------------------- */

$composed = ['partials.issue.list' => []];

if ($isAdmin) {
    $composed['partials.admin.issue.table'] = [];
}

foreach ($composed as $view => $data) {
    $html = View::make($view, $data)->render();

    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>');
    libxml_clear_errors();

    $orphans = 0;

    foreach ((new DOMXPath($dom))->query('//*[@data-linker-call]') as $node) {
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

DB::transaction(function () use ($created) {
    Issue::whereKey(array_filter($created))->get()->each->delete();
    Issue::where('subject', '改過的主旨')->delete();
});

check('測試資料已清除', Issue::where('subject', '改過的主旨')->doesntExist());

echo "\n".($failed === 0 ? "全部通過\n" : "$failed 項失敗\n");

exit($failed === 0 ? 0 : 1);
