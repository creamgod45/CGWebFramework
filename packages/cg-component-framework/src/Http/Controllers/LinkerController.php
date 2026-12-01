<?php

namespace Cg\ComponentFramework\Http\Controllers;

use Cg\ComponentFramework\Http\Requests\LinkerRequest;
use Cg\ComponentFramework\Support\Linker\InstanceStore;
use Cg\ComponentFramework\Support\Linker\LinkerDispatchResult;
use Cg\ComponentFramework\Support\Linker\LinkerMode;
use Cg\ComponentFramework\Support\Linker\LinkerRegistry;
use Cg\ComponentFramework\Support\Linker\LinkerResponse;
use Illuminate\Contracts\Cache\LockTimeoutException;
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
        if ($class === null || LinkerRegistry::mode($alias) !== LinkerMode::Stateful) {
            return $this->reply(LinkerResponse::policy(), $instance, 0, 404);
        }

        $suppliedRevision = (int) $request->integer('rev');

        try {
            $result = InstanceStore::synchronized(
                $userId,
                $instance,
                function () use ($alias, $class, $instance, $request, $suppliedRevision, $userId): LinkerDispatchResult {
                    $record = InstanceStore::read($userId, $instance);

                    // 過期是正常流程不是錯誤：TTL 到了、換人登入、重開瀏覽器都會走到這
                    if ($record === null || $record['alias'] !== $alias) {
                        return new LinkerDispatchResult(LinkerResponse::expired(), 0, 409);
                    }

                    // 樂觀鎖：比較與後續寫入必須在同一把鎖裡，否則兩個相同 rev 都可能成功
                    if ($suppliedRevision !== $record['rev']) {
                        return new LinkerDispatchResult(LinkerResponse::conflict(), $record['rev'], 409);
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
                            return new LinkerDispatchResult(LinkerResponse::expired(), 0, 409);
                        }
                    } elseif ($response->kind === LinkerResponse::KIND_VALIDATION) {
                        if (InstanceStore::renew($userId, $instance) === null) {
                            return new LinkerDispatchResult(LinkerResponse::expired(), 0, 409);
                        }
                    }

                    return new LinkerDispatchResult($response, $component->rev);
                },
            );
        } catch (LockTimeoutException) {
            $result = new LinkerDispatchResult(
                LinkerResponse::service(__('linker.busy')),
                $suppliedRevision,
            );
        }

        return $this->reply($result->response, $instance, $result->revision, $result->status);
    }

    protected function reply(LinkerResponse $response, string $instance, int $rev, int $status = 200): JsonResponse
    {
        return response()->json(
            $response->toArray() + ['instance' => $instance, 'rev' => $rev],
            $response->ok ? 200 : $status
        );
    }
}
