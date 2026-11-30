<?php

namespace Cg\ComponentFramework\Support\Linker;

use Illuminate\Foundation\Http\HtmlDumper;

/**
 * Laravel 的 HtmlDumper，只換掉「來源在哪一行」的判斷。
 *
 * 原本的判斷靠 vendor/.../dump.php 的 frame 往上數一層，
 * 從 $this->dump() 呼叫時會指到 LinkerComponent.php，看不出是哪個元件。
 */
class LinkerHtmlDumper extends HtmlDumper
{
    public function resolveDumpSource()
    {
        return LinkerDumps::source();
    }
}
