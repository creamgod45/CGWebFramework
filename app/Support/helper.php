<?php

if (! function_exists('toast')) {
    /**
     * 建立並 flash 一則 toast，下次頁面載入時自動彈出。
     *
     *   toast('已儲存', fn ($t) => $t->success()->timeout(3000));
     *   toast('已儲存', 'success');
     */
    function toast(string $message, Closure|array|string|null $config = null): array
    {
        return \App\Support\Notify::flash(
            \App\Support\Notify::toast($message, $config)
        );
    }
}

if (! function_exists('callout')) {
    /**
     * 建立並 flash 一則帶動作的 callout。
     *
     *   callout('確定要刪除這筆客戶？', function ($c) {
     *       $c->danger()
     *         ->title('刪除客戶')
     *         ->target('#customer-panel')
     *         ->confirm(fn ($a) => $a->url(route('customer.delete', $id), 'DELETE'))
     *         ->cancel();
     *   });
     */
    function callout(string $message, Closure|array|string|null $config = null): array
    {
        return \App\Support\Notify::flash(
            \App\Support\Notify::callout($message, $config)
        );
    }
}

if (! function_exists('dot_set')) {

    /**
     * 透過 Dot Notation 走訪並寫入陣列或物件
     *
     * @param  array|object  &$target  目標陣列或物件 (必須以傳參考方式傳入)
     * @param  string  $key  Dot 路徑 (例如 'user.profile.name')
     * @param  mixed  $value  要寫入的值
     */
    function dot_set(&$target, string $key, $value): void
    {
        // 將點標記路徑拆解為陣列
        $keys = explode('.', $key);

        // 走訪至倒數第二層，負責建立不存在的路徑結構
        while (count($keys) > 1) {
            $currentKey = array_shift($keys);

            if (is_array($target)) {
                // 若路徑不存在或非陣列/物件，預設初始化為空陣列
                if (! isset($target[$currentKey]) || (! is_array($target[$currentKey]) && ! is_object($target[$currentKey]))) {
                    $target[$currentKey] = [];
                }
                $target = &$target[$currentKey];
            } elseif (is_object($target)) {
                // 若路徑不存在或非陣列/物件，預設初始化為空物件 (stdClass)
                if (! isset($target->{$currentKey}) || (! is_array($target->{$currentKey}) && ! is_object($target->{$currentKey}))) {
                    $target->{$currentKey} = new stdClass;
                }
                $target = &$target->{$currentKey};
            } else {
                // 若途中遇到純量值 (Scalar)，強制覆蓋 (依需求可改為拋出例外)
                return;
            }
        }

        // 處理最後一層（寫入最終值）
        $lastKey = array_shift($keys);
        if (is_array($target)) {
            $target[$lastKey] = $value;
        } elseif (is_object($target)) {
            $target->{$lastKey} = $value;
        }
    }
}

if (! function_exists('dot_get')) {
    /**
     * 透過 Dot Notation 安全讀取陣列或物件的值
     *
     * @param  array|object  $target  目標陣列或物件
     * @param  string  $key  Dot 路徑 (例如 'user.profile.name')
     * @param  mixed  $default  若找不到路徑時的回傳預設值
     * @return mixed
     */
    function dot_get($target, string $key, $default = null)
    {
        // 如果沒有指定路徑，直接回傳原始目標
        if (empty($key)) {
            return $target;
        }

        $keys = explode('.', $key);

        foreach ($keys as $segment) {
            if (is_array($target) && array_key_exists($segment, $target)) {
                // 處理陣列讀取
                $target = $target[$segment];
            } elseif (is_object($target) && property_exists($target, $segment)) {
                // 處理物件讀取
                $target = $target->{$segment};
            } else {
                // 若途中遇到無法匹配的路徑，立即中斷並回傳預設值
                return $default;
            }
        }

        return $target;
    }
}
