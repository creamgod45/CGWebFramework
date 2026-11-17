<?php

use App\Attributes\Linker\Authorize;
use App\Attributes\Linker\Computable;
use App\Attributes\Linker\RequiresAuth;
use App\Attributes\Linker\RequiresVerified;
use App\Attributes\Linker\Validate;
use App\Http\LinkerComponents\LinkerComponent;
use App\Models\User;
use App\Support\Linker\LinkerMode;
use App\Support\Linker\LinkerRegistry;
use App\Support\Linker\LinkerResponse;
use App\Support\Linker\StatelessLinkerToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Linker 存取控制屬性
|--------------------------------------------------------------------------
| #[RequiresAuth] / #[RequiresVerified] / #[Authorize] 可標在類別或方法上。
| 類別與方法疊加，方法不能放寬類別；檢查順序固定是 登入 → 信箱 → 權限。
*/

/** 類別層級：必須登入 */
#[RequiresAuth]
class AccessProbeMemberLinker extends LinkerComponent
{
    public static string $alias = 'accessProbeMember';

    public static function mode(): LinkerMode
    {
        return LinkerMode::Stateless;
    }

    #[Computable]
    public function ping(array $args): LinkerResponse
    {
        return $this->ok(['pong' => true]);
    }

    /** 方法層級再加一道：信箱要驗證 */
    #[Computable]
    #[RequiresVerified]
    public function sensitive(array $args): LinkerResponse
    {
        return $this->ok(['sensitive' => true]);
    }

    #[Computable]
    #[Validate(['name' => 'required|string'])]
    public function validated(array $args): LinkerResponse
    {
        return $this->ok(['name' => $args['name']]);
    }
}

/** 類別層級：信箱已驗證 + Gate，方法再疊一個 Gate；Authorize 故意寫在 RequiresVerified 前面 */
#[Authorize('access-probe.class')]
#[RequiresVerified]
class AccessProbeStaffLinker extends LinkerComponent
{
    public static string $alias = 'accessProbeStaff';

    #[Computable]
    public function view(array $args): LinkerResponse
    {
        return $this->ok(['viewed' => true]);
    }

    #[Computable]
    #[Authorize('access-probe.method')]
    public function manage(array $args): LinkerResponse
    {
        return $this->ok(['managed' => true]);
    }
}

/** 規則寫在共用基底類別上，子類別要繼承 */
#[RequiresAuth]
abstract class AccessProbeBaseLinker extends LinkerComponent {}

class AccessProbeInheritedLinker extends AccessProbeBaseLinker
{
    public static string $alias = 'accessProbeInherited';

    #[Computable]
    public function ping(array $args): LinkerResponse
    {
        return $this->ok(['pong' => true]);
    }
}

/** 沒有任何存取屬性：行為與改版前相同 */
class AccessProbeOpenLinker extends LinkerComponent
{
    public static string $alias = 'accessProbeOpen';

    #[Computable]
    public function ping(array $args): LinkerResponse
    {
        return $this->ok(['pong' => true]);
    }
}

beforeEach(function () {
    LinkerRegistry::flush();
    LinkerRegistry::registerMany([
        AccessProbeMemberLinker::$alias => AccessProbeMemberLinker::class,
        AccessProbeStaffLinker::$alias => AccessProbeStaffLinker::class,
        AccessProbeInheritedLinker::$alias => AccessProbeInheritedLinker::class,
        AccessProbeOpenLinker::$alias => AccessProbeOpenLinker::class,
    ]);

    config(['linker.strict.referer' => false]);

    $this->allowClass = true;
    $this->allowMethod = true;
    Gate::define('access-probe.class', fn () => $this->allowClass);
    Gate::define('access-probe.method', fn () => $this->allowMethod);
});

afterEach(function () {
    LinkerRegistry::flush();
});

function accessCall(string $class, string $method, array $args = []): LinkerResponse
{
    return (new $class)->dispatch($method, $args, (int) (Auth::id() ?? 0));
}

it('blocks guests on a class marked #[RequiresAuth]', function () {
    $response = accessCall(AccessProbeMemberLinker::class, 'ping');

    expect($response->kind)->toBe(LinkerResponse::KIND_POLICY)
        ->and($response->message)->toBe(__('linker.unauthenticated'));

    $this->actingAs(User::factory()->unverified()->create());

    expect(accessCall(AccessProbeMemberLinker::class, 'ping')->ok)->toBeTrue();
});

it('adds a method-level #[RequiresVerified] on top of the class rule', function () {
    $this->actingAs(User::factory()->unverified()->create());

    $response = accessCall(AccessProbeMemberLinker::class, 'sensitive');

    expect($response->kind)->toBe(LinkerResponse::KIND_POLICY)
        ->and($response->message)->toBe(__('linker.unverified'))
        // 同一個類別裡沒有加標記的方法不受影響
        ->and(accessCall(AccessProbeMemberLinker::class, 'ping')->ok)->toBeTrue();

    $this->actingAs(User::factory()->create());

    expect(accessCall(AccessProbeMemberLinker::class, 'sensitive')->ok)->toBeTrue();
});

it('checks access before validating arguments', function () {
    // 沒登入、參數也不合法：要回 policy，不能讓驗證錯誤洩漏欄位規則
    $response = accessCall(AccessProbeMemberLinker::class, 'validated', []);

    expect($response->kind)->toBe(LinkerResponse::KIND_POLICY);
});

it('stacks class and method gates; a method cannot loosen its class', function () {
    $this->actingAs(User::factory()->create());

    expect(accessCall(AccessProbeStaffLinker::class, 'manage')->ok)->toBeTrue();

    // 類別的 Gate 不過：方法自己的 Gate 允許也沒用
    $this->allowClass = false;
    expect(accessCall(AccessProbeStaffLinker::class, 'manage')->kind)->toBe(LinkerResponse::KIND_POLICY)
        ->and(accessCall(AccessProbeStaffLinker::class, 'view')->kind)->toBe(LinkerResponse::KIND_POLICY);

    // 方法的 Gate 不過：只擋那一支
    $this->allowClass = true;
    $this->allowMethod = false;
    expect(accessCall(AccessProbeStaffLinker::class, 'manage')->kind)->toBe(LinkerResponse::KIND_POLICY)
        ->and(accessCall(AccessProbeStaffLinker::class, 'view')->ok)->toBeTrue();
});

it('checks identity before permissions regardless of declaration order', function () {
    // 類別上 Authorize 寫在 RequiresVerified 前面，訊息仍要是「請先登入 / 驗證」
    expect(accessCall(AccessProbeStaffLinker::class, 'view')->message)->toBe(__('linker.unauthenticated'));

    $this->actingAs(User::factory()->unverified()->create());

    expect(accessCall(AccessProbeStaffLinker::class, 'view')->message)->toBe(__('linker.unverified'));

    expect(array_map(
        fn (object $rule) => $rule::class,
        AccessProbeStaffLinker::accessRules(new ReflectionMethod(AccessProbeStaffLinker::class, 'manage')),
    ))->toBe([RequiresVerified::class, Authorize::class, Authorize::class]);
});

it('inherits class rules declared on a parent linker', function () {
    expect(accessCall(AccessProbeInheritedLinker::class, 'ping')->message)->toBe(__('linker.unauthenticated'))
        ->and(AccessProbeInheritedLinker::classAccessRules())->toHaveCount(1);
});

it('leaves linkers without access attributes unchanged', function () {
    expect(accessCall(AccessProbeOpenLinker::class, 'ping')->ok)->toBeTrue()
        ->and(AccessProbeOpenLinker::classAccessRules())->toBe([]);
});

it('enforces the rules through the stateless HTTP endpoint', function () {
    $user = User::factory()->unverified()->create();
    $url = StatelessLinkerToken::issue(AccessProbeMemberLinker::$alias, $user->id);

    $this->actingAs($user)
        ->postJson($url, ['method' => 'sensitive', 'args' => []])
        ->assertJsonPath('ok', false)
        ->assertJsonPath('kind', LinkerResponse::KIND_POLICY)
        ->assertJsonPath('message', __('linker.unverified'));

    $this->actingAs($user)
        ->postJson($url, ['method' => 'ping', 'args' => []])
        ->assertOk()
        ->assertJsonPath('data.pong', true);
});

it('shows effective rules in linker:list --methods', function () {
    // sensitive 這一行同時有類別的 @auth 與方法自己的 @verified；挑短的一行，
    // 長的那幾行在 80 欄的測試終端機會被 termwind 截掉
    $this->artisan('linker:list', ['--methods' => true])
        ->expectsOutputToContain('@auth @verified')
        ->assertSuccessful();
});
