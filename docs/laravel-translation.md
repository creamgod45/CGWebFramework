# Laravel 翻譯字典完全指南

> 對應版本：Laravel 13（`laravel/framework ^13.17`）
> 本文所有「行為」章節都由 `tests/Feature/LangNestedDirectoryTest.php` 實測驗證（17 passed / 36 assertions）。

---

## 目錄

1. [字典的六種型態](#1-字典的六種型態)
2. [解析順序：JSON 先於 group](#2-解析順序json-先於-group)
3. [key 的三層結構](#3-key-的三層結構)
4. [巢狀資料夾：內外同名字典怎麼共存](#4-巢狀資料夾內外同名字典怎麼共存)
5. [多個 lang root 的合併規則](#5-多個-lang-root-的合併規則)
6. [完整 API 對照表](#6-完整-api-對照表)
7. [佔位符與大小寫規則](#7-佔位符與大小寫規則)
8. [複數形（pluralization）](#8-複數形pluralization)
9. [Validation 的專屬三層結構](#9-validation-的專屬三層結構)
10. [Locale 控制與 fallback](#10-locale-控制與-fallback)
11. [Dot notation 全景（不只翻譯）](#11-dot-notation-全景不只翻譯)
12. [隱藏行為與陷阱清單](#12-隱藏行為與陷阱清單)
13. [本專案現況與建議](#13-本專案現況與建議)
14. [測試檔](#14-測試檔)

---

## 1. 字典的六種型態

| 型態 | 位置 | key 形式 | 巢狀 | 用途 |
|---|---|---|---|---|
| **Group（PHP array）** | `lang/{locale}/{group}.php` | `group.item.nested` | 無限層 | 主力，可分類、可回傳整個陣列 |
| **JSON（short key）** | `lang/{locale}.json` | 完整原文字串 | 平的（單層） | 直接用英文原句當 key |
| **Directory group** | `lang/{locale}/{dir}/{group}.php` | `dir/group.item` | 無限層 | 大型專案分模組（見 §4） |
| **Vendor namespace** | package 自帶 `lang/` | `pkg::group.item` | 無限層 | `Lang::addNamespace()` 註冊 |
| **Vendor override** | `lang/vendor/{pkg}/{locale}/{group}.php` | 同上 | 無限層 | 只覆蓋你寫的 key，其餘走原 package |
| **Runtime lines** | 記憶體 | 任意 | 由 key 決定 | `Lang::addLines()`，測試 / 套件用 |

> 第七種：自訂 loader。實作 `Illuminate\Contracts\Translation\Loader`，就能把字典搬到 DB / Redis / API。

---

## 2. 解析順序：JSON 先於 group

**最常被誤解的一點。** `Translator::get()` 原始碼：

```php
public function get($key, array $replace = [], $locale = null, $fallback = true)
{
    $locale = $locale ?: $this->locale;

    $this->load('*', '*', $locale);                        // ① 先載入 JSON
    $line = $this->loaded['*']['*'][$locale][$key] ?? null; // ② 用「原始 key」精確比對

    if (! isset($line)) {                                   // ③ JSON miss 才去 group
        [$namespace, $group, $item] = $this->parseKey($key);
        $locales = $fallback ? $this->localeArray($locale) : [$locale];

        foreach ($locales as $languageLineLocale) {
            if (! is_null($line = $this->getLine(...))) {
                return $line;
            }
        }

        $key = $this->handleMissingTranslationKey(...);      // ④ 缺 key hook
    }

    return $this->makeReplacements($line ?: $key, $replace); // ⑤ 找不到就回傳 key 本身
}
```

完整流程：

```
__('admin/customer.title')
 ①  lang/{locale}.json      ← 整串 "admin/customer.title" 精確比對（含點！）
 ②  miss → parseKey()       ← namespace / group / item
 ③  lang/{locale}/{group}.php     → Arr::get($lines, $item)
 ④  miss → lang/{fallback_locale}/{group}.php
 ⑤  全 miss → handleMissingKeysUsing() → 原樣回傳 "admin/customer.title"
```

**結論：JSON 永遠贏。** 只要 `lang/en.json` 有 `"customer.index"`，就算 `lang/en/customer.php` 也有 `'index'`，也永遠讀 JSON。

實測（`it checks the JSON bag BEFORE any group file`）：

```php
Lang::setLoaded(['*' => ['*' => ['en' => [
    'admin/customer.title' => 'JSON bag wins',
    'customer.index'       => 'JSON bag wins too',
]]]]);

__('admin/customer.title'); // 'JSON bag wins'   ← 蓋掉 lang/en/admin/customer.php
__('customer.index');       // 'JSON bag wins too' ← 蓋掉 lang/en/customer.php
```

> `Lang::addLines()` 寫進的是 **group bag** 不是 JSON bag，所以不能用它模擬 JSON 覆蓋。要動 JSON bag 只能 `setLoaded()` 或 `addJsonPath()`。

---

## 3. key 的三層結構

`NamespacedItemResolver::parseKey()` 的規則只有兩行：

```php
$group = $segments[0];                                   // 第一個點之前，全部是 group
$item  = implode('.', array_slice($segments, 1));        // 其餘全部是 item
```

```
courier :: admin/customer . deep.nested.key
└─────┬─────┘ └──────┬──────┘ └──────┬───────┘
  namespace       group            item
   (可省略)     (= 檔案路徑)    (Arr::get 巢狀路徑)
```

三個層次各自的意義：

| 層 | 分隔符 | 對應到 | 深度 |
|---|---|---|---|
| namespace | `::` | `Lang::addNamespace()` 註冊的目錄 | 最多 1 層 |
| group | 第一個 `.` 之前，**可含 `/`** | `{path}/{locale}/{group}.php` 檔案 | 目錄可無限深 |
| item | 第一個 `.` 之後 | `Arr::get()` 走進陣列 | 無限深 |

再加兩個正交維度：**locale** 與 **fallback_locale**。

---

## 4. 巢狀資料夾：內外同名字典怎麼共存

### 4.1 FileLoader 只做字串拼接

```php
protected function loadPaths(array $paths, $locale, $group)
{
    return (new Collection($paths))->reduce(function ($output, $path) use ($locale, $group) {
        if ($this->files->exists($full = "{$path}/{$locale}/{$group}.php")) {
            $output = array_replace_recursive($output, $this->files->getRequire($full));
        }
        return $output;
    }, []);
}
```

`$group` 直接塞進路徑，**沒有任何字元過濾**。所以 group 可以含 `/`，一層資料夾就這樣被打開了。

### 4.2 實際檔案佈局

```
lang/
├── en.json                       "customer.index": "Customer"
├── zh_TW.json                    "customer.index": "客戶"
├── en/
│   ├── customer.php              外層 group
│   ├── admin.php                 ← 與資料夾同名的 group 檔
│   └── admin/                    ← 資料夾
│       └── customer.php          內層 group
└── zh_TW/
    ├── customer.php
    └── admin/
        └── customer.php          (故意少一個 key，用來驗 fallback)
```

`lang/en/admin.php`：

```php
return [
    'title' => 'Admin area',
    'customer' => [                  // 只是陣列，跟 admin/ 資料夾無關
        'title' => 'Customer (from admin.php array)',
    ],
];
```

`lang/en/admin/customer.php`：

```php
return [
    'title'    => 'Customer (from admin/customer.php)',
    'list'     => ':count customers',
    'only_en'  => 'English only line',
    'deep'     => ['nested' => ['key' => 'Deep :thing']],
];
```

### 4.3 三種寫法、三種結果（實測）

| 寫法 | group | item | 讀到哪裡 | 結果 |
|---|---|---|---|---|
| `__('admin.title')` | `admin` | `title` | `lang/en/admin.php` | `Admin area` |
| `__('admin.customer.title')` | `admin` | `customer.title` | `lang/en/admin.php` 的**陣列** | `Customer (from admin.php array)` |
| `__('admin/customer.title')` | `admin/customer` | `title` | `lang/en/admin/customer.php` | `Customer (from admin/customer.php)` |

**核心規則：**

> `.` 永遠不會變成資料夾分隔線。要進資料夾，唯一的辦法是在 group 段寫 `/`。

```php
__('admin/customer.title');                          // ✅ 進資料夾
__('admin.customer.title');                          // ❌ 進的是 admin.php 裡的陣列
__('admin/customer.deep.nested.key', ['thing'=>'v']); // ✅ 資料夾 + 無限巢狀 → "Deep v"
```

多層資料夾一樣可以：

```php
__('modules/hr/employee.title');  // lang/en/modules/hr/employee.php
```

### 4.4 內外同名不會互相干擾

`admin.php` 和 `admin/` 是兩個**完全獨立的 group**，可以同時存在、不會衝突、不會合併：

```php
Lang::has('admin.title');           // true  → admin.php
Lang::has('admin/customer.title');  // true  → admin/customer.php
__('admin.customer.title') !== __('admin/customer.title'); // 兩者不同
```

### 4.5 locale 與 fallback 照常運作

```php
App::setLocale('zh_TW');

__('admin/customer.title');                  // 客戶（來自 admin/customer.php）
__('admin/customer.list', ['count' => 3]);   // 3 位客戶

// zh_TW/admin/customer.php 沒有 only_en → 掉到 fallback_locale (en)
__('admin/customer.only_en');                // 'English only line'

// 關掉 fallback（get() 第四參數）→ 回傳原始 key
Lang::get('admin/customer.only_en', [], 'zh_TW', false); // 'admin/customer.only_en'
```

**fallback 是逐 key 的，不是逐檔的。** 只要 zh_TW 檔存在，缺的那個 key 仍會單獨去 en 找。

### 4.6 整包取出

```php
$all = Lang::get('admin/customer');
// ['title'=>..., 'list'=>':count customers', 'only_en'=>..., 'deep'=>['nested'=>['key'=>'Deep :thing']]]
```

注意：**回傳陣列時佔位符不會被替換**（`makeReplacements()` 只吃字串）。要餵給前端就這樣丟：

```blade
<script>window.i18n = @json(Lang::get('admin/customer'));</script>
```

### 4.7 何時該用資料夾？

| 情境 | 建議 |
|---|---|
| 檔案 < 15 個 | 平放 `lang/en/*.php` |
| 模組化（admin / api / mail 各一群） | `lang/en/admin/*.php` |
| 想讓 IDE 跳轉 / 全域搜尋好找 | 資料夾比 `admin_customer.php` 好 |
| 第三方套件 | 用 `Lang::addNamespace()`，別用資料夾 |

**代價**：`admin/customer.title` 這種 key 幾乎沒有 IDE 補全支援，而且 Laravel 官方文件沒寫，team member 會看不懂 → 建議在 `CLAUDE.md` 或本文件備註。

---

## 5. 多個 lang root 的合併規則

```php
Lang::addPath(base_path('tests/Fixtures/lang'));   // 加一個 lang root
Lang::addJsonPath(base_path('tests/Fixtures/lang')); // 只加 JSON 來源
Lang::setLoaded([]);                                // 清掉已載入的 cache（必要！）
```

### 5.1 group 檔用 `array_replace_recursive` 合併

```php
// lang/en/admin/customer.php        → title, list, only_en, deep
// tests/Fixtures/lang/en/admin/customer.php → title, extra_only

Lang::get('admin/customer');
// title      → 後加入的 path 覆蓋
// list       → 保留（第一個 root 獨有）
// only_en    → 保留
// deep       → 保留
// extra_only → 新增（第二個 root 獨有）
```

**不是整檔取代，是遞迴 merge 到 leaf。** 這也是 vendor override（`lang/vendor/{pkg}/…`）能「只覆蓋一句」的原理。

### 5.2 `addPath()` 會順便註冊該目錄的 JSON（隱藏行為）

```php
protected function loadJsonPaths($locale)
{
    return (new Collection(array_merge($this->jsonPaths, $this->paths)))  // ← paths 也算 JSON path
        ->reduce(...);
}
```

所以 `Lang::addPath('/foo')` 之後，`/foo/en.json` 也會被載入。實測：加了 fixture path 之後，`admin/customer.title` 讀到的是 `tests/Fixtures/lang/en.json` 的值，而不是 group 檔的值 —— 因為 §2 的 JSON 優先。

**JSON 檔壞掉會丟例外**（不是靜默忽略）：

```
RuntimeException: Translation file [.../en.json] contains an invalid JSON structure.
```

---

## 6. 完整 API 對照表

### 讀取

```php
__('admin/customer.list', ['count' => 5]);              // 最常用
trans('admin/customer.list', ['count' => 5], 'zh_TW');  // 第三參數指定 locale
trans();                                                // 無參數 → Translator 實例
trans_choice('admin/customer.rows', $count);            // 複數
trans_choice('admin/customer.rows', $count, [], 'zh_TW');

Lang::get('admin/customer');                            // 整個陣列
Lang::get('admin/customer.title', [], 'zh_TW', false);  // 關 fallback
Lang::choice('admin/customer.rows', 3);
Lang::has('admin/customer.title');
Lang::hasForLocale('admin/customer.only_en', 'zh_TW');
```

### 註冊 / 注入

```php
Lang::addLines(['admin/customer.hi' => 'Hi :name'], 'en');   // group bag
Lang::addLines(['whatever' => 'x'], 'en', 'pkg');            // 指定 namespace
Lang::addNamespace('courier', $path);                        // → courier::admin/customer.title
Lang::addPath($path);                                        // 多一個 lang root（含 JSON）
Lang::addJsonPath($path);                                    // 只加 JSON
Lang::setLoaded([]);                                         // 清 in-memory cache
Lang::setSelector(new MyMessageSelector);                    // 自訂複數規則
Lang::handleMissingKeysUsing(fn ($key, $replace, $locale, $fallback) => Log::warning($key));
Lang::stringable(fn ($v) => ...);                            // 自訂替換值轉字串
```

### Blade

```blade
@lang('admin/customer.title')
@choice('admin/customer.rows', $n)
{{ __('admin/customer.deep.nested.key', ['thing' => $x]) }}
```

### Vendor namespace + 資料夾可以疊加

```php
Lang::addNamespace('courier', base_path('tests/Fixtures/lang'));
__('courier::admin/customer.extra_only');   // ✅ 實測通過
```

---

## 7. 佔位符與大小寫規則

```php
'created' => 'Customer ":name" created.',
```

| 寫法 | 行為 |
|---|---|
| `:name` | 原樣代入 |
| `:Name` | `ucfirst()` |
| `:NAME` | `mb_strtoupper()` |

```php
Lang::addLines(['admin/customer.hi' => 'a :name b :Name c :NAME'], 'en');
__('admin/customer.hi', ['name' => 'ken']);   // 'a ken b Ken c KEN'  ← 實測
```

隱藏細節：

- 替換前 key 會**依長度由長到短排序**，避免 `:name` 先把 `:name_full` 吃掉一半。
- 替換值可以是任何有 `__toString()` 的物件 / `Stringable`。
- 大小寫規則看的是**模板裡**的寫法，不是你傳進去的值。
- 巢狀陣列回傳時（`Lang::get('group')`）**不做替換**。

---

## 8. 複數形（pluralization）

```php
'rows' => '{0} none|{1} one customer|[2,*] :count customers',
'apples' => 'one apple|many apples',   // 簡寫，交給 locale 複數規則
```

```php
trans_choice('admin/customer.rows', 0);  // 'none'
trans_choice('admin/customer.rows', 1);  // 'one customer'
trans_choice('admin/customer.rows', 5);  // '5 customers'   ← :count 自動注入
```

- `{n}` 精確值、`[a,b]` 區間、`*` 無上限。
- `:count` 由 `trans_choice()` 自動塞，不用手動傳。
- 第二參數可傳 `array` 或 `Countable`，會自動 `count()`。
- 簡寫 `a|b` 走 `MessageSelector::getPluralIndex($locale)`。**中文只有一種形式**，所以 `zh_TW` 用簡寫時永遠拿第一段 → 中文一律用 `{0}|{1}|[2,*]` 明確式。

---

## 9. Validation 的專屬三層結構

`lang/{locale}/validation.php` 有一般 group 看不到的層級：

```php
return [
    'required' => 'The :attribute field is required.',   // 規則層

    'custom' => [
        'email' => [                        // 欄位
            'required' => '請填 Email',      // 規則   ← 三層
        ],
        'items.*.qty' => [                  // wildcard 欄位
            'numeric' => '數量必須是數字',
        ],
    ],

    'attributes' => [                       // :attribute 的顯示名
        'email' => '電子郵件',
    ],

    'values' => [                           // :value 的顯示名
        'plan' => ['pro' => '專業版'],
    ],
];
```

欄位名本身含 `.` 時，用反斜線跳脫：

```php
$request->validate(['user\.name' => 'required']);
```

---

## 10. Locale 控制與 fallback

```php
App::setLocale('zh_TW');
App::currentLocale();
App::isLocale('en');
config('app.fallback_locale');            // 預設 'en'
lang_path('en/admin/customer.php');
```

**逐 key fallback**，不是逐檔：zh_TW 有檔但缺 key，仍會單獨去 en 找那一個 key。

各套件的 locale 是**獨立的**，`App::setLocale()` 不會連動：

```php
Carbon::setLocale('zh_TW');      // 日期
Number::useLocale('zh_TW');      // 數字 / 貨幣
```

通知 / 郵件：

```php
class User implements HasLocalePreference {
    public function preferredLocale(): string { return $this->locale; }
}

Notification::locale('zh_TW')->send($users, new X);
(new InvoicePaid)->locale('zh_TW');
```

CLI：

```bash
php artisan lang:publish
```

---

## 11. Dot notation 全景（不只翻譯）

### 陣列 / 物件

```php
Arr::get($a, 'a.b.c', $default);
Arr::set / Arr::has / Arr::forget / Arr::pull
Arr::dot($a);      // 攤平成 'a.b.c' => v
Arr::undot($a);    // 還原
data_get($t, 'users.*.name');   // * wildcard，可穿 array / object / Collection / Model
data_set / data_fill / data_forget
```

### 設定 / 檢視 / 路由

```php
config('filedrop.max_size');
config(['app.locale' => 'zh_TW']);
view('pages.customer.index');        // 這裡的 . = 目錄分隔（跟 lang 不同！）
@include('components.layout.menu-item')
route('customer.index');
```

> **注意不一致**：`view()` 的 `.` **會**變成目錄分隔，`__()` 的 `.` **不會**。這是 Laravel 最容易誤導人的地方之一。

### Request / Session / 錯誤

```php
$request->input('user.name');
$request->has('a.b');
$request->only(['a.b']);
$request->validate(['items.*.qty' => 'required|numeric']);
session('user.name');
old('user.name');
@error('items.0.qty')
$errors->first('user.name');
```

### Collection / Eloquent

```php
$c->pluck('user.name')->groupBy('a.b')->sortBy('a.b')->where('a.b', 'x')->firstWhere('a.b', 'x');
Customer::with('files.owner')->whereHas('files.owner')->get();
$model->load('files.owner');
```

### 其他慣例

```php
Broadcast::channel('orders.{id}');
Gate::define('customer.update');
$mailable->markdown('emails.orders.shipped');
```

---

## 12. 隱藏行為與陷阱清單

| # | 陷阱 | 說明 / 解法 |
|---|---|---|
| 1 | **JSON 蓋掉 group** | `lang/en.json` 的 `"customer.index"` 永遠贏過 `lang/en/customer.php` 的 `'index'`。同一個 key 兩邊都寫 = 定時炸彈。 |
| 2 | **`.` 不是資料夾** | `__('admin.customer.title')` 進不了 `admin/` 資料夾。用 `admin/customer.title`。 |
| 3 | **`view()` 的 `.` 是資料夾** | 兩者規則相反，別套用同一套直覺。 |
| 4 | **找不到 key 不報錯** | `__()` 靜默回傳 key 本身。local 環境用 `Lang::handleMissingKeysUsing()` 抓：<br>`Lang::handleMissingKeysUsing(fn ($k) => Log::warning("missing lang: $k"));` |
| 5 | **`addPath()` 順便加 JSON path** | `loadJsonPaths()` 把 `paths` 也算進去。加 lang root 時該目錄的 `{locale}.json` 也會生效。 |
| 6 | **壞掉的 JSON 直接丟例外** | `RuntimeException: ... contains an invalid JSON structure.` |
| 7 | **`addLines()` 寫 group bag 不是 JSON bag** | 想模擬 JSON 只能 `setLoaded()` / `addJsonPath()`。 |
| 8 | **`Lang::get('group')` 回陣列時不做替換** | `:count` 原樣留著，適合丟給前端 i18n。 |
| 9 | **中文複數簡寫失效** | `'a\|b'` 在 zh_TW 永遠拿第一段。用 `{0}\|{1}\|[2,*]`。 |
| 10 | **`App::setLocale()` 不連動 Carbon / Number** | 各自 `Carbon::setLocale()` / `Number::useLocale()`。 |
| 11 | **key 本身含 `.` 時 `Arr::get` 取不到** | `data_get($arr, ['literal.key'])` —— 傳 **array** 時跳過 `explode('.')`，每個元素當一整段。 |
| 12 | **Validation 欄位含 `.`** | 用 `'user\.name' => 'required'` 反斜線跳脫。 |
| 13 | **HTML `name="a.b"`** | PHP 會把 query string 的 `.` 轉成 `_`。改用 `a[b]`。 |
| 14 | **`config:cache` 後 `env()` 回 null** | 只在 config 檔裡用 `env()`。 |
| 15 | **多 lang root 是遞迴 merge** | `array_replace_recursive`，只覆蓋重疊的 leaf；vendor override 就靠這個。 |
| 16 | **fallback 是逐 key** | 不是「檔案不存在才 fallback」。 |

---

## 13. 本專案現況與建議

現況：

```
lang/en.json          { "customer.index": "Customer", "customer.create": ..., "file.index": ..., "file.create": ... }
lang/zh_TW.json       { "customer.index": "客戶", ... }
lang/en/customer.php  [ 'index' => 'Customer', 'create' => 'Create Customer', ... ]
lang/zh_TW/customer.php [ 'index' => '客戶', ... ]
```

`lang/en/customer.php` 開頭的註解寫著：

> Menu labels used to live in `lang/*.json`; once a customer group exists, `__('customer.index')` resolves from this file, so these keys must stay.

**這句話的因果反了。** 依 §2 的解析順序，`__('customer.index')` 讀的是 **`lang/en.json`**，不是 `customer.php`。目前兩邊值剛好一樣（`Customer` / `客戶`）所以看不出來，但這是隱藏的雙重來源：

- 只改 `customer.php` 的 `'index'` → **畫面不會變**，會 debug 到懷疑人生。
- 只改 `en.json` → 畫面會變，`customer.php` 那行變成死碼。

建議二選一：

**A. 移除 JSON 的重複 key（推薦）** —— 讓 group 檔成為唯一來源：

```jsonc
// lang/en.json
{
    "file.index": "File",
    "file.create": "Create File"
}
```

`lang/en/customer.php` 的註解改成：

```php
// 選單標籤。lang/*.json 已移除同名 key，這裡是唯一來源。
// 注意：Translator 會先查 JSON，若 json 重新加入 "customer.index" 會靜默蓋掉這裡。
```

**B. 保留現狀但註明優先權** —— 註解改成：

```php
// 注意：lang/*.json 也有 "customer.index"，且 JSON 優先於 group 檔。
// 這裡的 'index' / 'create' 目前是死碼，僅作為 JSON 移除後的 fallback。
```

另外，`lang/` 底下已有 10 個 group 檔（auth / customer / emails / file / filedrop / pagination / passwords / profile / validation / view）。若之後要加 admin 後台或 API 專用字串，建議直接用資料夾：

```
lang/en/admin/customer.php   → __('admin/customer.title')
lang/en/api/error.php        → __('api/error.rate_limit')
```

並在 `bootstrap/app.php` 或 `AppServiceProvider::boot()` 加缺 key 偵測：

```php
if ($this->app->environment('local')) {
    Lang::handleMissingKeysUsing(function (string $key, array $replace, string $locale) {
        Log::channel('single')->warning("Missing translation [{$key}] for [{$locale}]");
    });
}
```

---

## 14. 測試檔

`tests/Feature/LangNestedDirectoryTest.php` — 17 tests / 36 assertions，全綠。

```bash
docker exec filament-test-case sh -c "cd /var/www/filament-test-case && php vendor/bin/pest tests/Feature/LangNestedDirectoryTest.php"
```

涵蓋：

| 測試 | 驗證的行為 |
|---|---|
| reaches a nested directory only through a slash | `admin/customer.title` 進得了資料夾 |
| does not reach the nested directory with a plain dot | `admin.customer.title` 讀的是 `admin.php` 的陣列 |
| keeps the sibling group file and the directory independent | 同名檔案與資料夾互不干擾 |
| supports unlimited nesting inside a directory group | `admin/customer.deep.nested.key` |
| resolves the directory group per locale | zh_TW 讀 `lang/zh_TW/admin/customer.php` |
| falls back to the fallback locale for a missing key | 逐 key fallback；`get(..., false)` 關閉 |
| reports has() correctly | `has` / `hasForLocale` |
| returns the whole directory group as an array | 佔位符不替換 |
| checks the JSON bag BEFORE any group file | **JSON 優先** |
| makes addPath register that root as a JSON path as well | `addPath` 的隱藏副作用 |
| merges group files from several lang roots | `array_replace_recursive` |
| lets an extra JSON path beat every group file | `addJsonPath` |
| applies placeholder casing rules | `:name` / `:Name` / `:NAME` |
| detects missing keys through handleMissingKeysUsing | 缺 key hook |
| supports directory groups under a vendor namespace | `courier::admin/customer.extra_only` |
| supports trans_choice on a directory group | `{0}｜{1}｜[2,*]` |
| renders a directory group from Blade | `@lang('admin/customer.title')` |

用到的 fixture：

```
lang/en/admin.php                          （新增，示範用）
lang/en/admin/customer.php                 （新增，示範用）
lang/zh_TW/admin/customer.php              （新增，示範用）
tests/Fixtures/lang/en/admin/customer.php  （測試用）
tests/Fixtures/lang/en.json                （測試用）
```

`lang/` 底下那三個 `admin*` 純示範，可直接刪；刪掉後把對應測試一起移除即可。
