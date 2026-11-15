<?php

/*
 * 原 scripts/issue-check.php：問題單的設計承諾。
 *   - 狀態機在伺服器：使用者送不合法的轉移會被擋
 *   - 兩個元件的暴露面不重疊：使用者端叫不到管理端的方法
 *   - 批次動作對每一張單重新過 policy
 *   - 客戶欄位不能掛到別人的客戶（寫入型 IDOR）
 *   - 附件只收自己上傳的 file id
 *   - 每次改動都留下編輯紀錄，而且只記真的變了的欄位
 *   - 模板的觸發都落在 @linker 掛載點與 @renderObject 物件內
 */

use App\Enums\IssueStatus;
use App\Http\LinkerComponents\IssueAdminLinker;
use App\Http\LinkerComponents\IssueLinker;
use App\Models\Issue;
use App\Models\User;
use App\Support\Issue\IssueService;
use App\Support\Linker\LinkerAction;
use App\Support\Linker\LinkerRegistry;
use App\Support\Linker\LinkerResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['linker.store' => null, 'issue.admin_ids' => []]);

    $this->user = User::factory()->create();
    $this->other = User::factory()->create();
    $this->actingAs($this->user);
    request()->setUserResolver(fn () => $this->user);
    regressionRenderContext();

    $this->linker = IssueLinker::mountNew($this->user->id);
    $this->service = app(IssueService::class);

    $this->save = function (array $overrides = [], ?Issue $editing = null): LinkerResponse {
        if ($editing) {
            $this->linker->dispatch('edit', ['id' => $editing->id], $this->user->id);
        }

        return $this->linker->dispatch('save', array_merge([
            'subject' => $editing?->subject ?? '檢查用問題單',
            'description' => $editing?->description ?? "第一行\n第二行",
            'product' => $editing?->product->value ?? 'core',
            'category' => $editing?->category->value ?? 'bug',
            'customer_id' => null,
            'files' => '',
        ], $overrides), $this->user->id);
    };

    $this->open = function (): Issue {
        expect(($this->save)()->ok)->toBeTrue();

        return Issue::where('user_id', $this->user->id)->latest('id')->firstOrFail();
    };
});

it('registers both linker components', function () {
    expect(LinkerRegistry::has('issue'))->toBeTrue()
        ->and(LinkerRegistry::has('issueAdmin'))->toBeTrue();
});

it('opens an issue with a server-assigned owner, code, status and revision', function () {
    $issue = ($this->open)();

    expect($issue->code)->toStartWith('ISS-')
        ->and($issue->user_id)->toBe($this->user->id)
        ->and($issue->status)->toBe(IssueStatus::Open)
        ->and($issue->revisions()->count())->toBe(1);
});

it('rejects invalid products and other users\' customers', function () {
    $invalid = ($this->save)(['subject' => '壞產品', 'product' => 'not-a-product']);

    expect($invalid->ok)->toBeFalse()
        ->and($invalid->kind)->toBe(LinkerResponse::KIND_VALIDATION)
        ->and($invalid->errors)->toHaveKey('product');

    $foreign = regressionCustomer($this->other);
    $idor = ($this->save)(['subject' => '別人的客戶', 'customer_id' => $foreign->id]);

    expect($idor->ok)->toBeFalse()
        ->and($idor->errors)->toHaveKey('customer_id');
});

it('attaches only the user\'s own files, as an array or a string, and links them in the detail', function () {
    $issue = ($this->open)();
    $mine = regressionFile($this->user);
    $foreign = regressionFile($this->other);

    // FileDrop 多檔會送 files[]，前端收成陣列
    ($this->save)(['files' => [$mine->id]], $issue);
    expect($issue->files()->whereKey($mine->id)->exists())->toBeTrue();

    // 單檔或舊寫法送字串
    ($this->save)(['files' => (string) $mine->id], $issue->refresh());
    expect($issue->files()->whereKey($mine->id)->exists())->toBeTrue();

    ($this->save)(['files' => [$foreign->id]], $issue->refresh());
    expect($issue->files()->whereKey($foreign->id)->exists())->toBeFalse();

    // 只帶檔名沒有網址的話，使用者看得到附件卻打不開
    $issue->load('files', 'revisions.user', 'customer', 'handler', 'assignees');
    $detail = View::make('partials.issue.detail', ['issue' => $issue])->render();

    expect($detail)->toContain($mine->url)
        ->toContain(e($mine->original_name));
});

it('records a revision only when something changed, with old and new values', function () {
    $issue = ($this->open)();
    $before = $issue->revisions()->count();

    ($this->save)([], $issue);
    expect($issue->revisions()->count())->toBe($before, '沒有改動就不寫紀錄');

    ($this->save)(['subject' => '改過的主旨'], $issue);
    $latest = $issue->refresh()->revisions()->first();

    expect($issue->revisions()->count())->toBe($before + 1)
        ->and($latest->changes['subject'])->toHaveKeys(['from', 'to'])
        ->and($latest->user_name)->toBe($this->user->name);
});

it('lets the reporter reply but not write internal notes, and hides internal notes from them', function () {
    $issue = ($this->open)();

    $reply = $this->linker->dispatch('reply', ['id' => $issue->id, 'body' => '開單者的回覆'], $this->user->id);

    expect($reply->ok)->toBeTrue()
        ->and($issue->comments()->where('body', '開單者的回覆')->exists())->toBeTrue();

    $internal = $this->linker->dispatch('reply', ['id' => $issue->id, 'body' => '偷寫的內部備註', 'internal' => true], $this->user->id);

    expect($internal->ok)->toBeFalse()
        ->and($internal->kind)->toBe(LinkerResponse::KIND_POLICY)
        ->and($issue->comments()->where('internal', true)->exists())->toBeFalse();

    // 過濾在查詢層：看不到內部備註的人查出來就是沒有
    $this->service->comment($issue, $this->user, '處理端的內部備註', internal: true);

    expect($issue->comments()->visibleTo(true)->count())->toBe($issue->comments()->visibleTo(false)->count() + 1);
});

it('enforces the status machine on the server', function () {
    $issue = ($this->open)();

    expect($issue->canTransitionTo(IssueStatus::Closed, asHandler: false))->toBeFalse()
        ->and($issue->canTransitionTo(IssueStatus::InProgress, asHandler: true))->toBeTrue();

    $response = $this->linker->dispatch('changeStatus', ['id' => $issue->id, 'status' => 'closed'], $this->user->id);

    expect($response->ok)->toBeFalse()
        ->and($response->kind)->toBe(LinkerResponse::KIND_SERVICE);
});

it('moves to in progress on assignment and keeps every handler as an assignee', function () {
    $issue = ($this->open)();

    $this->service->assignHandler($issue, $this->user, $this->user);
    $issue->refresh();

    expect($issue->status)->toBe(IssueStatus::InProgress)
        ->and($issue->assignees()->whereKey($this->user->id)->exists())->toBeTrue();

    $this->service->assignHandler($issue, $this->user, $this->other);

    expect($issue->refresh()->assignees()->whereKey($this->user->id)->exists())->toBeTrue()
        ->and($issue->assignees()->whereKey($this->other->id)->exists())->toBeTrue();
});

it('does not expose admin or non-computable methods on the user component', function () {
    $issue = ($this->open)();

    $bulk = $this->linker->dispatch('bulkDelete', ['ids' => [$issue->id]], $this->user->id);

    expect($bulk->ok)->toBeFalse()
        ->and($bulk->kind)->toBe(LinkerResponse::KIND_POLICY)
        ->and($this->linker->dispatch('query', [], $this->user->id)->ok)->toBeFalse();
});

it('runs the admin component only for admins', function () {
    $issue = ($this->open)();
    $admin = IssueAdminLinker::mountNew($this->user->id);
    $filter = fn () => $admin->dispatch('filter', ['keyword' => '', 'status' => '', 'product' => '', 'handler' => ''], $this->user->id);

    $denied = $filter();
    expect($denied->ok)->toBeFalse()
        ->and($denied->kind)->toBe(LinkerResponse::KIND_POLICY);

    config(['issue.admin_ids' => [$this->user->id]]);
    expect($this->user->can('viewAdmin', Issue::class))->toBeTrue();

    $response = $filter();
    $pipeline = $response->toArray()['pipeline'];

    expect($response->ok)->toBeTrue()
        ->and($pipeline)->toHaveCount(1)
        ->and($pipeline[0]['fn'])->toBe('render.fragment')
        ->and(collect($pipeline)->every(fn (array $step) => LinkerAction::has($step['fn'])))->toBeTrue();

    // 排序欄位白名單：亂送的欄位要落回預設，不能塞進 orderBy
    $admin->dispatch('sort', ['by' => 'password'], $this->user->id);
    expect($admin->state()['sort']['by'])->toBe('updated_at');

    // 下拉選「尚未指派」時不送 user；nullable 不會補上缺席的 key
    expect($admin->dispatch('assign', ['id' => $issue->id], $this->user->id)->ok)->toBeTrue()
        ->and($issue->refresh()->handler_id)->toBeNull();

    expect($admin->dispatch('assign', ['id' => $issue->id, 'user' => $this->user->id], $this->user->id)->ok)->toBeTrue()
        ->and($issue->refresh()->handler_id)->toBe($this->user->id);

    $bulk = $admin->dispatch('bulkStatus', ['ids' => [$issue->id], 'status' => 'resolved'], $this->user->id);

    expect($bulk->ok)->toBeTrue()
        ->and($issue->refresh()->status)->toBe(IssueStatus::Resolved)
        ->and(collect($bulk->toArray()['pipeline'])->contains(fn (array $step) => $step['fn'] === 'state.clear'))->toBeTrue();

    // 收回權限後立刻被擋：policy 真的是靠這個判斷
    config(['issue.admin_ids' => []]);
    $revoked = $filter();

    expect($revoked->ok)->toBeFalse()
        ->and($revoked->kind)->toBe(LinkerResponse::KIND_POLICY);
});

it('fills the customer dropdown both when included in the list and rendered alone', function () {
    $customer = regressionCustomer($this->user, ['name' => '下拉客戶']);

    expect(View::make('partials.issue.list')->render())->toContain(e($customer->name))
        ->and(View::make('partials.issue.form', ['issue' => null])->render())->toContain(e($customer->name));
});

it('shows the admin menu entry only to admins', function () {
    $menu = fn () => View::make('components.layout.menu-bar')->render();

    expect($menu())->not->toContain('admin/issue');

    config(['issue.admin_ids' => [$this->user->id]]);

    expect($menu())->toContain('admin/issue');
});

it('keeps every linker trigger inside a mount point and a render object', function () {
    ($this->open)();
    config(['issue.admin_ids' => [$this->user->id]]);

    foreach (['partials.issue.list', 'partials.admin.issue.table'] as $view) {
        expect(regressionOrphanLinkerTriggers(View::make($view)->render(), '//*[@data-linker-call]'))
            ->toBe(0, "{$view} 有觸發落在邊界外");
    }
});
