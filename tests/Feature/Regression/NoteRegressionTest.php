<?php

/*
 * 原 scripts/note-check.php：「看程式碼不容易發現、實際跑才會露出來」的東西。
 *   - syncTags 的擁有權（user_id 不在 $fillable，firstOrCreate 會安靜丟掉）
 *   - LIKE 萬用字元有沒有逃逸（沒逃就是全表命中）
 *   - components 模式的片段不可以自帶選單（會在元件裡長出第二個頁首）
 *   - results 片段不可以含篩選欄（重渲染會吃掉輸入焦點）
 *   - 標題一律逃逸（@lang 不過 e()，用 {{ __() }} 才對）
 */

use App\Http\Controllers\NoteController;
use App\Models\Note;
use App\Models\Notebook;
use App\Models\NoteTag;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    regressionRenderContext();

    $book = new Notebook(['name' => '檢查用分類', 'color' => 'blue']);
    $book->user_id = $this->user->id;
    $book->save();

    $this->note = new Note([
        'title' => '檢查用 <script>alert(1)</script>',
        'body' => "行一\n行二",
        'pinned' => true,
        'notebook_id' => $book->id,
    ]);
    $this->note->user_id = $this->user->id;
    $this->note->save();

    $this->controller = app(NoteController::class);
    // syncTags 是 protected，綁一個閉包進去呼叫
    $this->syncTags = Closure::bind(
        function (Note $note, array $names) {
            $this->syncTags($note, $names);
        },
        $this->controller,
        NoteController::class,
    );
});

it('creates, de-duplicates and prunes tags with the owner set', function () {
    ($this->syncTags)($this->note, ['工作', 'urgent', '工作']);

    expect($this->note->load('tags')->tags)->toHaveCount(2)
        ->and(NoteTag::where('user_id', $this->user->id)->whereIn('name', ['工作', 'urgent'])->count())
        ->toBe(2, 'firstOrCreate 會把不在 $fillable 的 user_id 丟掉');

    ($this->syncTags)($this->note, ['工作']);

    expect($this->note->load('tags')->tags)->toHaveCount(1);
});

it('searches with escaped LIKE wildcards and filters archived notes', function () {
    $mine = fn () => Note::ownedBy($this->user->id);

    expect($mine()->matching('檢查用')->count())->toBeGreaterThanOrEqual(1)
        ->and($mine()->matching('%')->count())->toBe(0, '沒逃逸就會全部命中')
        ->and($mine()->archived(false)->whereKey($this->note->id)->exists())->toBeTrue();

    $this->note->archived_at = now();
    $this->note->save();

    expect($mine()->archived(true)->whereKey($this->note->id)->exists())->toBeTrue();
});

it('renders every fragment without menus where they do not belong and with escaped titles', function () {
    $render = fn (array $params, string $method = 'components') => $this->controller->renderCallSafely($params, $method)->render();

    $html = [
        'list (components)' => $render(['mode' => 'list']),
        'list (page)' => $render(['mode' => 'list'], 'page'),
        'results' => $render(['mode' => 'results', 'keyword' => '檢查用']),
        'form' => $render(['mode' => 'form', 'id' => $this->note->id]),
        'detail' => $render(['mode' => 'detail', 'id' => $this->note->id]),
    ];

    // 選單列的根節點是 <nav class="flyout-menu">
    expect($html['list (components)'])->not->toContain('flyout-menu')
        ->and($html['list (page)'])->toContain('flyout-menu')
        ->and($html['results'])->not->toContain('data-state-bind="keyword"')
        ->and($html['results'])->not->toContain('id="note-list-results"')
        ->and(substr_count($html['list (components)'], 'id="note-list-results"'))->toBe(1);

    foreach ($html as $label => $fragment) {
        expect($fragment)->not->toContain('<script>alert(1)</script>', "{$label} 的標題沒有逃逸");
    }

    preg_match('/data-state-init="([^"]*)"/', $html['list (components)'], $match);

    expect($match)->toHaveKey(1)
        ->and($match[1])->not->toContain('"');
});

it('does not let another user read the note', function () {
    $this->actingAs(User::factory()->create());

    expect(fn () => $this->controller->renderCallSafely(['mode' => 'detail', 'id' => $this->note->id], 'components'))
        ->toThrow(AuthorizationException::class);
});
