<?php

/*
 * 原 scripts/linker-check.php（原本是「會讀寫目前資料庫與 cache 的手動工具，不可掛進自動測試」；
 * 改成 Pest 後一律跑在測試資料庫與 array cache，可以安全地進 CI）。
 *
 * 驗的是契約而不是實作：
 *   - 沒標 #[Computable] 的方法叫不到；沒標 #[Validate] 的方法收不到參數
 *   - 驗證失敗回 validation kind + errors
 *   - pipeline 只能出現註冊過的動作
 *   - 實例狀態存得回來；別的使用者讀不到
 *   - 別的使用者的資料過不了 #[Authorize]
 *   - 每個 data-linker-call 都同時落在 @linker 掛載點與 @renderObject 物件裡面
 */

use App\Http\LinkerComponents\CustomerLinker;
use App\Models\Customer;
use App\Models\User;
use App\Support\Linker\InstanceStore;
use App\Support\Linker\LinkerAction;
use App\Support\Linker\LinkerAttributes;
use App\Support\Linker\LinkerRegistry;
use App\Support\Linker\LinkerResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['linker.store' => null]);

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    request()->setUserResolver(fn () => $this->user);
    regressionRenderContext();

    $this->component = CustomerLinker::mountNew($this->user->id);
    $this->call = fn (string $method, array $args = []) => $this->component->dispatch($method, $args, $this->user->id);
});

it('resolves registered components and actions only', function () {
    expect(LinkerRegistry::has('customer'))->toBeTrue()
        ->and(LinkerRegistry::resolve('nope'))->toBeNull()
        ->and(LinkerAction::has('render.fragment'))->toBeTrue()
        ->and(LinkerAction::has('evil.exec'))->toBeFalse();
});

it('stores a mounted instance that other users cannot read, and forgets it', function () {
    $record = InstanceStore::read($this->user->id, $this->component->instance);

    expect($this->component->instance)->toMatch('/^[0-9a-f-]{36}$/')
        ->and($record['alias'] ?? null)->toBe('customer')
        ->and(InstanceStore::read($this->user->id + 999999, $this->component->instance))->toBeNull();

    InstanceStore::forget($this->user->id, $this->component->instance);

    expect(InstanceStore::read($this->user->id, $this->component->instance))->toBeNull();
});

it('refuses non-computable and unknown methods', function (string $method) {
    $response = ($this->call)($method);

    expect($response->ok)->toBeFalse()
        ->and($response->kind)->toBe(LinkerResponse::KIND_POLICY);
})->with(['query', 'notExists']);

it('validates arguments and reports field errors', function () {
    $invalid = ($this->call)('checkEmail', ['email' => 'not-an-email']);

    expect($invalid->ok)->toBeFalse()
        ->and($invalid->kind)->toBe(LinkerResponse::KIND_VALIDATION)
        ->and($invalid->errors)->toHaveKey('email');

    $valid = ($this->call)('checkEmail', ['email' => 'nobody-'.uniqid().'@example.com']);

    expect($valid->ok)->toBeTrue()
        ->and($valid->data['emailTaken'])->toBeFalse();
});

it('answers searches with data and a pipeline of registered actions, escaping LIKE wildcards', function () {
    regressionCustomer($this->user, ['name' => '甲客戶']);
    regressionCustomer($this->user, ['name' => '乙客戶']);

    $response = ($this->call)('search', ['keyword' => '']);
    $payload = $response->toArray();

    expect($response->ok)->toBeTrue()
        ->and($response->data)->toHaveKey('matchCount')
        ->and($payload['pipeline'])->toHaveCount(1)
        ->and(collect($payload['pipeline'])->every(fn (array $step) => LinkerAction::has($step['fn'])))->toBeTrue()
        ->and(json_encode($payload))->not->toContain('function(');

    // 不逃逸的話 '%' 會命中全部
    expect($response->data['matchCount'])->toBe(2)
        ->and(($this->call)('search', ['keyword' => '%'])->data['matchCount'])->toBe(0);
});

it('lets users edit their own customers but not other users\' ones', function () {
    $foreign = regressionCustomer(User::factory()->create());
    $mine = regressionCustomer($this->user);

    $denied = ($this->call)('edit', ['id' => $foreign->id]);

    expect($denied->ok)->toBeFalse()
        ->and($denied->kind)->toBe(LinkerResponse::KIND_POLICY);

    expect(($this->call)('edit', ['id' => $mine->id])->ok)->toBeTrue()
        ->and($this->component->state()['editing'])->toBe($mine->id);
});

it('creates, updates and removes a customer through the component', function () {
    $email = 'linker-'.uniqid().'@example.com';

    $this->component->fillState(['editing' => null, 'keyword' => '']);
    $created = ($this->call)('save', ['name' => '檢查用客戶', 'email' => $email, 'phone' => '0900000000']);
    $customer = Customer::where('email', $email)->first();
    $steps = array_column($created->toArray()['pipeline'], 'fn');

    expect($created->ok)->toBeTrue()
        ->and($customer)->not->toBeNull()
        ->and($customer->user_id)->toBe($this->user->id)
        ->and($this->component->state()['editing'])->toBeNull()
        ->and($steps)->toHaveCount(4)
        ->and(array_slice($steps, 0, 2))->toBe(['ui.toast', 'state.clear']);

    $duplicate = ($this->call)('save', ['name' => '重複', 'email' => $email]);

    expect($duplicate->kind)->toBe(LinkerResponse::KIND_VALIDATION)
        ->and($duplicate->errors)->toHaveKey('email');

    // 更新走伺服器記住的 editing，前端不送 id
    ($this->call)('edit', ['id' => $customer->id]);
    expect($this->component->state()['editing'])->toBe($customer->id);

    expect(($this->call)('save', ['name' => '改過的名字', 'email' => $email])->ok)->toBeTrue()
        ->and($customer->refresh()->name)->toBe('改過的名字')
        ->and(Customer::where('email', $email)->count())->toBe(1);

    $this->component->fillState(['editing' => null, 'keyword' => '']);

    expect(($this->call)('remove', ['id' => $customer->id])->ok)->toBeTrue()
        ->and(Customer::whereKey($customer->id)->exists())->toBeFalse();
});

it('refuses avatar files that belong to someone else or do not exist', function () {
    $customer = regressionCustomer($this->user);
    $foreignFile = regressionFile(User::factory()->create());

    ($this->call)('edit', ['id' => $customer->id]);
    $foreign = ($this->call)('save', ['name' => '改頭像', 'email' => $customer->email, 'avatar_file' => $foreignFile->id]);

    expect($foreign->ok)->toBeFalse()
        ->and($foreign->kind)->toBe(LinkerResponse::KIND_POLICY);

    ($this->call)('edit', ['id' => $customer->id]);
    $missing = ($this->call)('save', ['name' => '假檔案', 'email' => $customer->email, 'avatar_file' => 999999999]);

    expect($missing->ok)->toBeFalse()
        ->and($missing->kind)->toBe(LinkerResponse::KIND_VALIDATION);
});

it('rejects pipeline actions with missing arguments or unknown names', function () {
    expect(fn () => LinkerResponse::ok()->call('render.fragment', ['target' => '#x']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => LinkerResponse::ok()->call('evil.exec', ['code' => 'alert(1)']))->toThrow(InvalidArgumentException::class);
});

it('renders @linkerBind as escaped JSON the frontend can read', function () {
    $bind = (string) LinkerAttributes::bind([
        ['on' => 'input', 'call' => 'preview', 'debounce' => 300, 'args' => 'keyword'],
        ['on' => 'blur', 'call' => 'commit', 'args' => 'form', 'confirm' => '確定送出？'],
    ]);

    $decoded = json_decode(html_entity_decode(substr($bind, strlen('data-linker-bind="'), -1), ENT_QUOTES), true);

    expect($bind)->toStartWith('data-linker-bind="')
        ->and(substr_count($bind, '&quot;call&quot;'))->toBe(2)
        // 屬性值裡的雙引號一律變 &quot;，整段只剩界定屬性的那兩個
        ->and(substr_count($bind, '"'))->toBe(2)
        ->and($decoded[1]['confirm']['message'] ?? null)->toBe('確定送出？')
        ->and($decoded[0]['debounce'] ?? null)->toBe(300);

    $linkerJs = regressionSource('resources/js/linker.js');

    expect($linkerJs)->toContain('[data-linker-call], [data-linker-bind]')
        ->toContain('const pending = new WeakMap()')
        ->toContain('cancelPending(element)')
        ->toContain("PREVENT_BY_DEFAULT = ['click', 'submit']");
});

it('rejects invalid @linkerBind specs at development time', function (array $bindings) {
    expect(fn () => LinkerAttributes::bind($bindings))->toThrow(InvalidArgumentException::class);
})->with([
    '認不得的 key' => [[['call' => 'save', 'onn' => 'click']]],
    '不合法的 call' => [[['call' => 'save(); alert(1)']]],
    '不合法的 on' => [[['call' => 'save', 'on' => 'click onerror=1']]],
    'debounce 不是整數' => [[['call' => 'save', 'debounce' => '300']]],
    '重複的同事件同方法' => [[['on' => 'click', 'call' => 'save'], ['on' => 'click', 'call' => 'save']]],
    '空的綁定清單' => [[]],
]);

it('keeps every trigger inside a mount point and a render object in composed views', function () {
    $customer = regressionCustomer($this->user);

    expect(regressionOrphanLinkerTriggers(View::make('partials.customer.list')->render()))->toBe(0)
        ->and(regressionOrphanLinkerTriggers(View::make('partials.customer.detail', ['customer' => $customer])->render()))->toBe(0);
});
