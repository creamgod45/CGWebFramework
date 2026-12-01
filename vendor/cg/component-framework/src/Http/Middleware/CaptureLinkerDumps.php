<?php

namespace Cg\ComponentFramework\Http\Middleware;

use Cg\ComponentFramework\Support\Linker\LinkerDumps;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Linker 端點專用：呼叫期間的 dump()/dd() 不寫進回應本文，
 * 改放進 JSON 的 debug 欄位。細節見 LinkerDumps。
 */
class CaptureLinkerDumps
{
    public function handle(Request $request, Closure $next): Response
    {
        LinkerDumps::start();

        try {
            $response = $next($request);
        } finally {
            $collected = LinkerDumps::stop();
        }

        return LinkerDumps::attach($response, $collected);
    }
}
