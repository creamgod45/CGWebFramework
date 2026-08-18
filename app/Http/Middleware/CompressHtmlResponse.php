<?php

namespace App\Http\Middleware;

use App\Support\HtmlMinifier;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * 把回應的 HTML 縮排壓掉。
 *
 * render-blade 的片段在 RenderBladeController 裡自己處理（那是 JSON 的
 * 一個欄位，不會經過這裡）。這個中介層負責一般的整頁回應。
 *
 * 只碰 Illuminate\Http\Response 而且 Content-Type 是 text/html 的回應 ——
 * 串流（StreamedResponse）、檔案下載（BinaryFileResponse）、JSON、重導
 * 全部跳過。前兩者連 getContent() 都不該呼叫。
 *
 * 關掉：APP_MINIFY_HTML=false
 */
class CompressHtmlResponse
{
    public function handle(Request $request, Closure $next): BaseResponse
    {
        $response = $next($request);

        if (! config('app.minify_html')) {
            return $response;
        }

        if (! $response instanceof Response) {
            return $response;
        }

        if (! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            return $response;
        }

        $content = $response->getContent();

        if (! is_string($content) || $content === '') {
            return $response;
        }

        return $response->setContent(HtmlMinifier::compress($content));
    }
}
