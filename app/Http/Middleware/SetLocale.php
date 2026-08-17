<?php

namespace App\Http\Middleware;

use App\Support\TranslationExporter;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 把 session 裡的語系套用到這次請求。
 * 必須排在 StartSession 之後，所以是 append 到 web 群組。
 */
class SetLocale
{
    public function __construct(protected TranslationExporter $exporter)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('locale');

        if ($locale && in_array($locale, $this->exporter->locales(), true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
