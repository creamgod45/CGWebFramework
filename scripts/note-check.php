<?php

/**
 * Notebook 小筆記的回歸檢查。會真的打資料庫，建立測試資料後自己清掉。
 *
 *   php scripts/note-check.php
 *
 * 資料庫在 WSL 的 docker 裡，WSL 閒置會自己收掉，跑之前先確認它活著：
 *   wsl -- docker ps
 *
 * 這裡檢查的都是「看程式碼不容易發現、實際跑才會露出來」的東西：
 *   - syncTags 的擁有權（user_id 不在 $fillable，firstOrCreate 會安靜丟掉）
 *   - LIKE 萬用字元有沒有逃逸（沒逃就是全表命中）
 *   - components 模式的片段不可以自帶選單（會在元件裡長出第二個頁首）
 *   - results 片段不可以含篩選欄（重渲染會吃掉輸入焦點）
 *   - 標題一律逃逸（@lang 不過 e()，用 {{ __() }} 才對）
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\NoteController;
use App\Models\Note;
use App\Models\Notebook;
use App\Models\NoteTag;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;

$failed = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $failed;

    $failed += $ok ? 0 : 1;

    printf("  %s  %-40s %s\n", $ok ? 'OK  ' : 'FAIL', $label, $ok ? '' : $detail);
}

$user = User::query()->first();

if (! $user) {
    echo "沒有使用者可以測，先建一個\n";
    exit(1);
}

Auth::setUser($user);
// 正式請求時由 ShareErrorsFromSession 中介層塞進來，CLI 要自己補
View::share('errors', new ViewErrorBag);
request()->setUserResolver(fn () => $user);

echo "以 user #{$user->id} 執行\n\n";

$book = new Notebook(['name' => '檢查用分類 '.uniqid(), 'color' => 'blue']);
$book->user_id = $user->id;
$book->save();

$note = new Note([
    'title' => '檢查用 <script>alert(1)</script>',
    'body' => "行一\n行二",
    'pinned' => true,
    'notebook_id' => $book->id,
]);
$note->user_id = $user->id;
$note->save();

$controller = app(NoteController::class);

// syncTags 是 protected，綁一個閉包進去呼叫
$sync = Closure::bind(
    function (Note $n, array $names) { $this->syncTags($n, $names); },
    $controller,
    NoteController::class
);

/* 標籤 ------------------------------------------------------------- */

$sync($note, ['工作', 'urgent', '工作']);
$note->load('tags');

check('syncTags 建立並去重', $note->tags->count() === 2, $note->tags->pluck('name')->implode('/'));
check(
    '標籤帶得到 user_id',
    NoteTag::where('user_id', $user->id)->whereIn('name', ['工作', 'urgent'])->count() === 2,
    'firstOrCreate 會把不在 $fillable 的 user_id 丟掉'
);

$sync($note, ['工作']);
$note->load('tags');
check('syncTags 移除多餘關聯', $note->tags->count() === 1);

/* 查詢範圍 --------------------------------------------------------- */

check('scopeMatching 找得到', Note::ownedBy($user->id)->matching('檢查用')->count() >= 1);
check('scopeMatching 逃逸 %', Note::ownedBy($user->id)->matching('%')->count() === 0, '沒逃逸就會全部命中');
check('scopeArchived(false)', Note::ownedBy($user->id)->archived(false)->whereKey($note->id)->exists());

$note->archived_at = now();
$note->save();
check('scopeArchived(true)', Note::ownedBy($user->id)->archived(true)->whereKey($note->id)->exists());
$note->archived_at = null;
$note->save();

/* 片段渲染 --------------------------------------------------------- */

$html = [];

$modes = [
    'list (components)' => [['mode' => 'list'], 'components'],
    'list (page)' => [['mode' => 'list'], 'page'],
    'results' => [['mode' => 'results', 'keyword' => '檢查用'], 'components'],
    'form (編輯)' => [['mode' => 'form', 'id' => $note->id], 'components'],
    'detail' => [['mode' => 'detail', 'id' => $note->id], 'components'],
];

foreach ($modes as $label => [$params, $method]) {
    try {
        $html[$label] = $controller->renderCallSafely($params, $method)->render();
        check("渲染 $label", true);
    } catch (Throwable $e) {
        check("渲染 $label", false, $e->getMessage());
    }
}

/* 這幾條都是實測撞過的坑 -------------------------------------------- */

// 選單列的根節點是 <nav class="flyout-menu">
check('components 模式不自帶選單', ! str_contains($html['list (components)'] ?? '', 'flyout-menu'));
check('page 模式自帶選單', str_contains($html['list (page)'] ?? '', 'flyout-menu'));
check('results 不含篩選欄', ! str_contains($html['results'] ?? '', 'data-state-bind="keyword"'));
check('results 不含注入點本身', ! str_contains($html['results'] ?? '', 'id="note-list-results"'));
check('list 只有一個注入點', substr_count($html['list (components)'] ?? '', 'id="note-list-results"') === 1);
check(
    '標題全部逃逸',
    ! collect($html)->contains(fn (string $h) => str_contains($h, '<script>alert(1)</script>')),
    '@lang 不過 e()，帶使用者資料要用 {{ __() }}'
);

preg_match('/data-state-init="([^"]*)"/', $html['list (components)'] ?? '', $m);
check('data-state-init 有輸出且逃逸', isset($m[1]) && ! str_contains($m[1], '"'), html_entity_decode($m[1] ?? ''));

/* 授權 ------------------------------------------------------------- */

$other = User::where('id', '!=', $user->id)->first();

if ($other) {
    Auth::setUser($other);

    try {
        $controller->renderCallSafely(['mode' => 'detail', 'id' => $note->id], 'components');
        check('別人讀不到這一篇', false, 'policy 沒有擋下來');
    } catch (Throwable $e) {
        check('別人讀不到這一篇', str_contains(get_class($e), 'Authorization'), get_class($e));
    }

    Auth::setUser($user);
} else {
    echo "  --    只有一個使用者，跳過授權檢查\n";
}

/* 清理 ------------------------------------------------------------- */

DB::transaction(function () use ($note, $book, $user) {
    $note->tags()->sync([]);
    $note->delete();
    NoteTag::where('user_id', $user->id)->whereIn('name', ['工作', 'urgent'])->delete();
    $book->delete();
});

check('測試資料已清除', Note::whereKey($note->id)->doesntExist());

echo "\n".($failed === 0 ? "全部通過\n" : "$failed 項失敗\n");

exit($failed === 0 ? 0 : 1);
