<?php

namespace Cg\ComponentFramework\Support\Linker;

use RuntimeException;

/**
 * 把一行註冊寫進既有的檔案。
 *
 * Linker 的兩張表刻意是手寫的 array literal（稽核時要看得完），所以產生器
 * 不能「自動掃描目錄」—— 那會讓「哪些東西被暴露」失去單一答案。它能做的是
 * **幫你把那一行寫對、寫進正確的位置、而且不會重複**。
 *
 * 定位用一個明寫的標記註解，不是猜括號、不是 regex 拆 PHP：
 *
 *   LinkerRegistry::registerMany([
 *       'customer' => CustomerLinker::class,
 *       // make:linker          ← 新的一行插在這裡上面
 *   ]);
 *
 * 標記留在原地不動，所以插十次就是十行，順序穩定。標記本身也在告訴讀的人
 * 「這張表有產生器會寫進來」。
 *
 * 找不到標記就**什麼都不做並回報** —— 檔案被改過的時候，寧可讓人手動貼一行，
 * 也不要猜一個位置寫進去。
 */
class RegistrationWriter
{
    /** 真的寫進去了 */
    public const CREATED = 'created';

    /** 已經有一模一樣的東西，沒有動 */
    public const EXISTS = 'exists';

    /** 找不到標記，沒有動 */
    public const MISSING_MARKER = 'missing-marker';

    public function __construct(protected string $path) {}

    public function exists(): bool
    {
        return is_file($this->path);
    }

    /**
     * 在標記那一行之前插入一行，縮排跟著標記走。
     *
     * @param  string  $marker  標記那一行去掉縮排之後的**完整內容**，例如 '// make:linker'
     * @param  string  $line  要插入的整行內容（不含縮排與換行）
     * @param  string  $duplicate  用來判斷「已經有了」的片段，通常是別名或動作名
     * @return string self::CREATED / self::EXISTS / self::MISSING_MARKER
     */
    public function insertBefore(string $marker, string $line, string $duplicate): string
    {
        if (! $this->exists()) {
            throw new RuntimeException("找不到檔案：{$this->path}");
        }

        $contents = (string) file_get_contents($this->path);

        if (str_contains($contents, $duplicate)) {
            return self::EXISTS;
        }

        // 檔案是 CRLF 就跟著 CRLF，不要因為寫一行就把整個檔案的換行換掉
        $eol = str_contains($contents, "\r\n") ? "\r\n" : "\n";
        $lines = explode($eol, $contents);

        foreach ($lines as $index => $text) {
            /*
             * 整行比對，不是 str_contains。
             *
             * 這裡踩過一次：用包含比對的話，**docblock 裡那句「php artisan
             * make:linker Order」會先被命中**，於是註冊被寫進註解中間 ——
             * 檔案還是能跑（它在 /** *​/ 裡面），所以完全沒有症狀，只有
             * 「別名明明加了卻叫不動」。
             *
             * 順帶擋掉另一個：'make:linker' 是 'make:linker-action' 的前綴，
             * 包含比對會讓元件的標記命中動作的標記那一行。
             */
            if (trim($text) !== $marker) {
                continue;
            }

            // 標記自己的縮排就是新行該有的縮排
            $indent = substr($text, 0, strlen($text) - strlen(ltrim($text)));

            array_splice($lines, $index, 0, [$indent.$line]);

            file_put_contents($this->path, implode($eol, $lines));

            return self::CREATED;
        }

        return self::MISSING_MARKER;
    }
}
