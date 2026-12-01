<?php

namespace Cg\ComponentFramework\Support;

/**
 * 壓掉 HTML 裡不必要的空白。
 *
 * 為什麼不是一行 preg_replace('/\s+/', ' ', $html) —— 那樣會壞五件事：
 *
 *   1. 屬性值裡的空白是資料。<input value="a  b"> 壓成 "a b" 是資料損壞，
 *      表單送出時使用者的內容就被改掉了。
 *   2. <pre> / <textarea> 的空白會直接顯示出來。
 *   3. <script> 裡把換行拿掉，// 行註解會把它後面整行程式吃掉。
 *   4. <template> 是 FileDrop 自訂版型的來源，內容必須原封不動。
 *   5. 常見的 >\s+< → >< 更是錯的：<span>a</span> <span>b</span>
 *      之間那個空白會顯示，拿掉就變成 "ab"。
 *
 * 所以做法分三步：
 *   a. 不能碰的區塊先換成佔位符（佔位符用 \x00 包住，HTML 裡不會出現）
 *   b. 剩下的切成「標籤」與「文字節點」——
 *      文字節點的連續空白壓成一個空白（HTML 本來就這樣算），
 *      標籤內只壓「引號外面」的空白，屬性值原封不動
 *   c. 還原佔位符
 *
 * 前提：屬性值裡不會有裸的 >。Blade 的 {{ }} 與 RenderAttributes::bag()
 * 都走 e()，符合這個前提。哪天有人改用 {!! !!} 輸出屬性值就會破。
 */
class HtmlMinifier
{
    /** 內容必須原封不動的標籤 */
    /**
     * trim 用的字元集。
     *
     * 不能用 trim() 的預設值 —— 它包含 \0，會把佔位符前後那兩個
     * NUL 咬掉，於是 strtr() 對不上，輸出就留著 htmlmin0 這種字串。
     * 只有「整個輸入就是一個受保護元素」時才會踩到，很容易漏測。
     */
    protected const WHITESPACE = ' 	
';

    protected const PROTECTED_TAGS = ['pre', 'textarea', 'script', 'style', 'template'];

    public static function compress(string $html): string
    {
        if (trim($html, self::WHITESPACE) === '') {
            return $html;
        }

        [$html, $keep] = self::protect($html);

        $html = trim(self::squeeze($html), self::WHITESPACE);

        return $keep === [] ? $html : strtr($html, $keep);
    }

    /**
     * 把不能碰的區塊抽出來換成佔位符。
     *
     * @return array{0: string, 1: array<string, string>}
     */
    protected static function protect(string $html): array
    {
        // preg_* 在超大輸入上可能回 null（回溯上限）或 false。
        // 那時一律原樣回傳 —— 寧可不壓，也不能吐出半截 HTML
        $keep = [];
        $index = 0;

        $stash = function (array $match) use (&$keep, &$index): string {
            // \x00 在 HTML 輸出裡不會出現，所以佔位符不可能撞到內容。
            // 佔位符本身沒有空白，squeeze() 不會動到它
            $token = "\x00htmlmin".$index++."\x00";
            $keep[$token] = $match[0];

            return $token;
        };

        // 條件註解要整段保留，裡面可能有 > 會把標籤切錯
        $html = preg_replace_callback('/<!--\[if.*?<!\[endif\]-->/is', $stash, $html) ?? $html;

        foreach (self::PROTECTED_TAGS as $tag) {
            $html = preg_replace_callback(
                '#<'.$tag.'\b[^>]*>.*?</'.$tag.'\s*>#is',
                $stash,
                $html
            ) ?? $html;
        }

        return [$html, $keep];
    }

    /** 切成標籤與文字節點分別處理 */
    protected static function squeeze(string $html): string
    {
        $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false) {
            return $html;
        }

        $out = '';

        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }

            $out .= $part[0] === '<' && str_ends_with($part, '>')
                ? self::squeezeTag($part)
                // 文字節點：連續空白壓成一個。留一個而不是全拿掉，
                // 因為 inline 元素之間的那個空白是會顯示的
                : preg_replace('/\s+/', ' ', $part);
        }

        return $out;
    }

    /**
     * 標籤內的空白：只壓引號外面的。
     *
     * 這個 alternation 的順序就是正確性的關鍵 —— 引號區段先被吃掉，
     * 所以裡面的空白永遠碰不到後面那個 \s+ 分支。
     */
    protected static function squeezeTag(string $tag): string
    {
        return preg_replace_callback(
            '/"[^"]*"|\'[^\']*\'|\s+/',
            fn (array $match) => $match[0][0] === '"' || $match[0][0] === "'"
                ? $match[0]
                : ' ',
            $tag
        ) ?? $tag;
    }
}
