<?php

namespace App\Http\Controllers;

use App\Support\TranslationExporter;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    /** 寫入 session 後導回原頁 */
    public function __invoke(Request $request, string $locale, TranslationExporter $exporter)
    {
        // 白名單只認 lang/ 底下真實存在的語系目錄
        abort_unless(in_array($locale, $exporter->locales(), true), 404);

        $request->session()->put('locale', $locale);

        return back(fallback: route('welcome'));
    }
}
