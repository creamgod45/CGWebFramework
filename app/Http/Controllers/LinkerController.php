<?php

namespace App\Http\Controllers;

use App\Http\Requests\LinkerRequest;
use App\Support\Linker\InstanceStore;
use App\Support\Linker\LinkerRegistry;
use App\Support\Linker\LinkerResponse;
use Illuminate\Http\JsonResponse;

/**
 * Linker 的唯一端點。
 *
 * 整個模組只有這一條路由 —— 這就是「省掉 Route / Controller / Resource」
 * 的實際兌現方式：新增業務不再開路由，而是在元件上加一個 #[Computable]。
 *
 * 這裡只做傳輸層該做的事：解析、找實例、rev 檢查、派發、存回、序列化。
 * 授權與驗證在元件裡（見 LinkerComponent::dispatch），因為那是業務的一部分。
 */
class LinkerController extends Controller
{
    public function __invoke(LinkerRequest $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $alias = $request->string('component')->toString();
        $instance = $request->string('instance')->toString();

        $class = LinkerRegistry::resolve($alias);

        // 別名表是白名單。前端連類別存不存在都不知道
        if ($class === null) {
            return $this->reply(LinkerResponse::policy(), $instance, 0, 404);
        }

        $record = InstanceStore::read($userId, $instance);

        // 過期是正常流程不是錯誤：TTL 到了、換人登入、重開瀏覽器都會走到這
        if ($record === null || $record['alias'] !== $alias) {
            return $this->reply(LinkerResponse::expired(), $instance, 0, 409);
        }

        // 樂觀鎖：前端帶著自己知道的 rev 來，不合代表中間有別的請求改過
        $rev = (int) $request->integer('rev');

        if ($rev !== $record['rev']) {
            return $this->reply(LinkerResponse::conflict(), $instance, $record['rev'], 409);
        }

        $component = new $class;
        $component->instance = $instance;
        $component->rev = $record['rev'];
        $component->fillState($record['state']);
        $component->booted();

        $response = $component->dispatch(
            $request->string('method')->toString(),
            (array) $request->input('args', []),
            $userId,
        );

        // 只有成功才推進版本號 —— 失敗的呼叫不該讓其他分頁的 rev 失效
        if ($response->ok) {
            $component->rev++;

            if (! $component->persist($userId)) {
                return $this->reply(LinkerResponse::expired(), $instance, 0, 409);
            }
        } elseif ($response->kind === LinkerResponse::KIND_VALIDATION) {
            if (InstanceStore::renew($userId, $instance) === null) {
                return $this->reply(LinkerResponse::expired(), $instance, 0, 409);
            }
        }

        return $this->reply($response, $instance, $component->rev);
    }

    protected function reply(LinkerResponse $response, string $instance, int $rev, int $status = 200): JsonResponse
    {
        return response()->json(
            $response->toArray() + ['instance' => $instance, 'rev' => $rev],
            $response->ok ? 200 : $status
        );
    }
}
