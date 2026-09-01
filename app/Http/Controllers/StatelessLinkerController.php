<?php

namespace App\Http\Controllers;

use App\Http\Requests\StatelessLinkerRequest;
use App\Support\Linker\LinkerMode;
use App\Support\Linker\LinkerRegistry;
use App\Support\Linker\LinkerResponse;
use App\Support\Linker\StatelessLinkerToken;
use Illuminate\Http\JsonResponse;

class StatelessLinkerController extends Controller
{
    public function __invoke(StatelessLinkerRequest $request): JsonResponse
    {
        $alias = (string) $request->route('alias');
        $class = LinkerRegistry::resolve($alias);

        if ($class === null || LinkerRegistry::mode($alias) !== LinkerMode::Stateless) {
            return $this->reply(LinkerResponse::policy(), status: 404);
        }

        $component = new $class;

        $args = (array) $request->input('args', []);
        $requestId = $request->validated('request_id');

        if (is_string($requestId)) {
            $args['request_id'] = $requestId;
        }

        $response = $component->dispatch(
            $request->string('method')->toString(),
            $args,
            (int) $request->user()->id,
        );

        $renewedUrl = null;

        if ($response->ok || $response->kind === LinkerResponse::KIND_VALIDATION) {
            $renewedUrl = StatelessLinkerToken::renew(
                $alias,
                (int) $request->user()->id,
                (int) $request->query('absolute_expires_at'),
            );
        }

        return $this->reply($response, $renewedUrl);
    }

    protected function reply(LinkerResponse $response, ?string $renewedUrl = null, int $status = 200): JsonResponse
    {
        $payload = $response->toArray();

        if ($renewedUrl !== null) {
            $payload['url'] = $renewedUrl;
        }

        return response()->json($payload, $response->ok ? 200 : $status);
    }
}
