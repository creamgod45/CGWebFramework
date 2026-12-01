<?php

/*
 * 產生 wiki 的「元件」章節（中文 wiki/components/、英文 wiki/en/components/）。
 *
 *   php scripts/wiki-components/generate.php           驗證範例並寫檔
 *   php scripts/wiki-components/generate.php --check   只驗證，並檢查文件是否與目前程式一致
 *
 * 資料來源：
 *   - 元件清單、分類：App\Component\Catalog\BuiltinComponents（和 component:list 同一份）
 *   - 建構子、方法、選項值：反射（所以新增方法或選項後重跑就會更新）
 *   - 說明與範例：scripts/wiki-components/examples.php（每段範例都會先在本 repo 實際渲染）
 *
 * 文件使用套件命名空間 Cg\ComponentFramework\；本 repo 原始碼是 App\，驗證時自動換回。
 */

use App\Component\Action\Action;
use App\Component\Catalog\BuiltinComponents;
use App\Component\Catalog\ComponentCategory;
use App\Component\Component;
use App\Component\Contracts\RenderableNode;
use App\Component\Field\Field;
use Illuminate\Contracts\Console\Kernel;

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$check = in_array('--check', $argv, true);

const PACKAGE_NS = 'Cg\\ComponentFramework\\';

/* --------------------------------------------------------------------------
 * 驗證範例
 * ----------------------------------------------------------------------- */

/** @var array<string, array{zh: string, en: string, uses: list<string>, code: string, setup?: string, verify?: string}> $examples */
$examples = require __DIR__.'/examples.php';
$definitions = BuiltinComponents::definitions();
$failures = [];

foreach ($definitions as $definition) {
    $id = $definition->id();

    if (! isset($examples[$id])) {
        $failures[] = "[{$id}] examples.php 缺少這個元件";

        continue;
    }

    try {
        $node = runExample($examples[$id]);

        if (! $node instanceof RenderableNode) {
            throw new RuntimeException('範例沒有回傳元件節點');
        }

        if (trim($node->toHtml()) === '') {
            throw new RuntimeException('渲染結果是空的');
        }
    } catch (Throwable $e) {
        $failures[] = "[{$id}] ".$e->getMessage();
    }
}

foreach (array_diff(array_keys($examples), array_map(fn ($d) => $d->id(), $definitions)) as $orphan) {
    $failures[] = "[{$orphan}] 不在 BuiltinComponents 裡";
}

if ($failures !== []) {
    fwrite(STDERR, "範例驗證失敗，未寫入任何檔案：\n  ".implode("\n  ", $failures)."\n");
    exit(1);
}

/** @param array{uses: list<string>, code: string, setup?: string, verify?: string} $example */
function runExample(array $example): mixed
{
    $uses = implode('', array_map(fn ($use) => 'use App\\'.$use.";\n", $example['uses']));
    $body = ($example['setup'] ?? '')."\n".($example['verify'] ?? $example['code']);
    $file = tempnam(sys_get_temp_dir(), 'cg-example-');
    file_put_contents($file, "<?php\n{$uses}\nreturn function () { {$body} };\n");

    try {
        return (require $file)();
    } finally {
        unlink($file);
    }
}

/* --------------------------------------------------------------------------
 * 反射：建構子、方法、選項值
 * ----------------------------------------------------------------------- */

/** 方法名稱 → 對應的選項常數 */
const OPTION_CONSTANTS = [
    'COLORS' => 'color', 'SIZES' => 'size', 'VARIANTS' => 'variant', 'TYPES' => 'type',
    'ORIENTATIONS' => 'orientation', 'PLACEMENTS' => 'placement', 'WIDTHS' => 'width',
    'SHAPES' => 'shape', 'STATUSES' => 'status', 'ASPECTS' => 'aspect', 'EFFECTS' => 'effect',
    'ALIGNMENTS' => 'align', 'ALIGNS' => 'align', 'TONES' => 'tone', 'FITS' => 'fit',
    'SPACINGS' => 'spacing', 'GAPS' => 'gap', 'DIRECTIONS' => 'direction', 'JUSTIFIES' => 'justify',
    'MODES' => 'mode', 'DISPLAY_FORMATS' => 'displayFormat', 'HEIGHTS' => 'height', 'TOOLS' => 'tools',
    'ANIMATIONS' => 'animation', 'POSITIONS' => 'position', 'PRELOADS' => 'preload',
    'CROSS_ORIGINS' => 'crossOrigin', 'TARGETS' => 'target', 'ACTIVATIONS' => 'activation',
    'SELECTION_MODES' => 'selection', 'TAGS' => 'as', 'CURSORS' => 'cursor', 'THEMES' => 'theme',
    'EXPORT_FORMATS' => 'exportable', 'RANGES' => 'time',
];

/** 不列在「方法」裡的內部方法 */
const INTERNAL_METHODS = [
    'make', 'requiresMultipart', 'bodyId', 'modalAttributes', 'pageAttributes', 'safePageUrl',
    'sanitize', 'spec', 'resolvedRows', 'resolvedDriver', 'driverName', 'assertColor',
    'macro', 'mixin', 'flushMacros', 'flushPresets', 'tapSpec', 'when', 'unless',
];

function shortType(string $type): string
{
    $type = preg_replace('/(?:[A-Za-z_]+\\\\)+([A-Za-z_]+)/', '$1', $type);

    return str_replace('?', '?', $type);
}

function signature(ReflectionMethod $method): string
{
    $params = array_map(static function (ReflectionParameter $p): string {
        $out = $p->getType() !== null ? shortType((string) $p->getType()).' ' : '';
        $out .= ($p->isVariadic() ? '...' : '').'$'.$p->getName();

        if ($p->isDefaultValueAvailable()) {
            $default = $p->getDefaultValue();
            $out .= ' = '.match (true) {
                $default === null => 'null',
                is_bool($default) => $default ? 'true' : 'false',
                is_string($default) => "'".$default."'",
                is_array($default) => $default === [] ? '[]' : "['".implode("', '", $default)."']",
                default => (string) $default,
            };
        }

        return $out;
    }, $method->getParameters());

    return $method->getName().'('.implode(', ', $params).')';
}

/** @return array{make: string, methods: list<string>, options: array<string, list<string>>} */
function describe(string $class): array
{
    $reflection = new ReflectionClass($class);
    $bases = [Component::class];

    if (is_subclass_of($class, Action::class)) {
        $bases[] = Action::class;
    }

    if (is_subclass_of($class, Field::class)) {
        $bases[] = Field::class;
    }

    $methods = [];

    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        $name = $method->getName();

        if ($method->isStatic() || str_starts_with($name, '__') || in_array($name, INTERNAL_METHODS, true)
            || preg_match('/^(get|is|has)[A-Z]/', $name)) {
            continue;
        }

        foreach ($bases as $base) {
            if (method_exists($base, $name)) {
                continue 2;
            }
        }

        $methods[] = signature($method);
    }

    $options = [];

    foreach ($reflection->getConstants() as $constant => $values) {
        if (isset(OPTION_CONSTANTS[$constant]) && is_array($values) && array_is_list($values)) {
            $options[OPTION_CONSTANTS[$constant].'()'] = $values;
        }
    }

    return [
        'make' => $reflection->getShortName().'::'.signature($reflection->getMethod('make')),
        'methods' => $methods,
        'options' => $options,
    ];
}

/** 基底類別自己的公開方法（給首頁的「共用方法」用） */
function baseMethods(string $class, array $exclude = []): array
{
    $names = [];

    foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        $name = $method->getName();

        if ($method->isStatic() || str_starts_with($name, '__') || in_array($name, $exclude, true)
            || preg_match('/^(get|is|has)[A-Z]/', $name) || in_array($name, INTERNAL_METHODS, true)) {
            continue;
        }

        $names[$name] = signature($method);
    }

    ksort($names);

    return $names;
}

/* --------------------------------------------------------------------------
 * 文字
 * ----------------------------------------------------------------------- */

$categoryEn = [
    'primitive' => 'Primitives', 'action' => 'Actions', 'field' => 'Form Fields', 'data' => 'Data',
    'feedback' => 'Feedback', 'navigation' => 'Navigation', 'status' => 'Status & Progress',
    'content' => 'Content & Media', 'overlay' => 'Overlays', 'structure' => 'Page Structure',
    'accessibility' => 'Accessibility',
];

$categoryIntro = [
    'primitive' => ['最小的呈現單位：圖示、標題、圖片、標籤與排版容器。', 'The smallest building blocks: icons, headings, images, labels and layout.'],
    'action' => ['使用者按下去會發生事情的元件。全部共用「動作元件」的方法（顏色、大小、圖示、開關 Modal、呼叫 Linker）。', 'Things users click. All share the action methods (color, size, icon, modal toggles, Linker calls).'],
    'field' => ['表單輸入。全部共用「欄位元件」的方法（標籤、說明、錯誤、必填、停用、綁定前端狀態）。', 'Form inputs. All share the field methods (label, helper text, errors, required, disabled, client state).'],
    'data' => ['呈現結構化資料：表格、圖表、分頁標籤、摺疊面板、清單與樹狀結構。', 'Structured data: tables, charts, tabs, accordions, lists and trees.'],
    'feedback' => ['告訴使用者發生了什麼事：提示、強調區塊與浮動通知。', 'Telling users what happened: alerts, callouts and toasts.'],
    'navigation' => ['在頁面之間移動：麵包屑、導覽選單與分頁。', 'Moving between pages: breadcrumbs, menus and pagination.'],
    'status' => ['進度與載入狀態。', 'Progress and loading states.'],
    'content' => ['內容與媒體：卡片、頭像、輪播、檔案、引言、音訊與影片。', 'Content and media: cards, avatars, carousels, files, quotes, audio and video.'],
    'overlay' => ['浮在頁面上的介面：對話框、抽屜、浮動內容與提示文字。', 'Interfaces that float above the page: modals, drawers, popovers and tooltips.'],
    'structure' => ['頁面骨架：頁首、頁尾、主視覺與欄位群組。', 'Page skeleton: header, footer, hero and field groups.'],
    'accessibility' => ['無障礙輔助元件。', 'Accessibility helpers.'],
];

$t = [
    'zh' => [
        'make' => '建構', 'options' => '可用選項', 'methods' => '方法一覽', 'example' => '範例',
        'shared_action' => '另外可用所有[動作元件共用方法](./#動作元件共用方法)。',
        'shared_field' => '另外可用所有[欄位元件共用方法](./#欄位元件共用方法)。',
        'shared_node' => '所有元件都能用[共用方法](./#所有元件共用方法)（key、visible、class、attributes、view…）。',
        'generated' => '這一頁由 `scripts/wiki-components/generate.php` 依原始碼產生，範例都經過實際渲染驗證。',
    ],
    'en' => [
        'make' => 'Constructor', 'options' => 'Options', 'methods' => 'All methods', 'example' => 'Example',
        'shared_action' => 'All [shared action methods](./#shared-action-methods) are also available.',
        'shared_field' => 'All [shared field methods](./#shared-field-methods) are also available.',
        'shared_node' => 'Every component also has the [common methods](./#common-methods) (key, visible, class, attributes, view…).',
        'generated' => 'Generated from source by `scripts/wiki-components/generate.php`; every example is rendered as part of the build.',
    ],
];

function docCode(array $example): string
{
    $uses = array_map(fn ($use) => 'use '.PACKAGE_NS.$use.';', $example['uses']);

    if (str_contains($example['code'], 'User::')) {
        $uses[] = 'use App\\Models\\User;';
    }

    sort($uses);
    $code = preg_replace('/^return /m', '', $example['code']);

    return implode("\n", $uses)."\n\n".$code;
}

/* --------------------------------------------------------------------------
 * 輸出
 * ----------------------------------------------------------------------- */

$byCategory = [];

foreach ($definitions as $definition) {
    $byCategory[$definition->category()->value][] = $definition;
}

$order = array_map(fn (ComponentCategory $c) => $c->value, ComponentCategory::cases());
$byCategory = array_replace(array_flip(array_intersect($order, array_keys($byCategory))), $byCategory);

$outputs = [];

foreach (['zh' => 'wiki/components', 'en' => 'wiki/en/components'] as $lang => $dir) {
    $l = $t[$lang];

    foreach ($byCategory as $category => $items) {
        $title = $lang === 'zh' ? ComponentCategory::from($category)->label() : $categoryEn[$category];
        $md = "# {$title}\n\n".$categoryIntro[$category][$lang === 'zh' ? 0 : 1]."\n\n";
        $md .= "::: info\n".$l['shared_node']."\n:::\n\n";

        foreach ($items as $definition) {
            $class = $definition->componentClass();
            $info = describe($class);
            $example = $examples[$definition->id()];
            $short = (new ReflectionClass($class))->getShortName();

            $md .= "## {$short}\n\n";
            $md .= '<Badge type="info" text="'.$definition->id().'" /> ';
            $md .= implode(' ', array_map(fn ($tag) => '<Badge type="tip" text="'.$tag.'" />', $definition->tags()))."\n\n";
            $md .= $example[$lang]."\n\n";
            $md .= "```php\n".docCode($example)."\n```\n\n";
            $md .= '**'.$l['make']."**：`{$info['make']}`\n\n";

            if ($info['options'] !== []) {
                $md .= '**'.$l['options']."**\n\n";

                foreach ($info['options'] as $method => $values) {
                    $md .= "- `{$method}`：".implode(' · ', array_map(fn ($v) => "`{$v}`", $values))."\n";
                }

                $md .= "\n";
            }

            if ($info['methods'] !== []) {
                $md .= '::: details '.$l['methods'].' ('.count($info['methods']).")\n";
                $md .= implode("\n", array_map(fn ($m) => "- `{$m}`", $info['methods']))."\n:::\n\n";
            }

            if (is_subclass_of($class, Action::class)) {
                $md .= $l['shared_action']."\n\n";
            } elseif (is_subclass_of($class, Field::class)) {
                $md .= $l['shared_field']."\n\n";
            }
        }

        $md .= "---\n\n<small>".$l['generated']."</small>\n";
        $outputs["{$dir}/{$category}.md"] = $md;
    }

    $outputs["{$dir}/index.md"] = indexPage($lang, $byCategory, $examples, $categoryEn, $categoryIntro, $l);
}

function indexPage(string $lang, array $byCategory, array $examples, array $categoryEn, array $categoryIntro, array $l): string
{
    $zh = $lang === 'zh';
    $s = fn (string $a, string $b) => $zh ? $a : $b;
    $count = array_sum(array_map('count', $byCategory));

    $md = '# '.$s('元件總覽', 'Components')."\n\n";
    $md .= $s(
        "框架內建 **{$count} 個元件**，全部用 PHP 組合、在伺服器渲染成 HTML。每個元件都實作 `Htmlable`，可以直接在 Blade 輸出，也可以放進 Schema、Page、Cluster 組成整頁。",
        "The framework ships **{$count} components**, composed in PHP and rendered to HTML on the server. Every component implements `Htmlable`, so you can echo it in Blade or nest it inside a Schema, Page or Cluster."
    )."\n\n";

    $md .= '## '.$s('三十秒上手', 'In thirty seconds')."\n\n";
    $md .= $s('在 controller 或頁面類別裡組出節點：', 'Build nodes in a controller or page class:')."\n\n";
    $md .= "```php\nuse ".PACKAGE_NS."Component\\Button\\Button;\nuse ".PACKAGE_NS."Component\\Card\\Card;\nuse ".PACKAGE_NS."Component\\TextInput\\TextInput;\nuse ".PACKAGE_NS."Page\\Page;\nuse ".PACKAGE_NS."Schema\\Form;\n\n";
    $md .= "\$page = Page::make('".$s('聯絡我們', 'Contact us')."')\n    ->key('contact')\n    ->schemas([\n        Form::make([\n            Card::make('".$s('留下訊息', 'Leave a message')."')->body([\n                TextInput::make('email', 'Email')->type('email')->required(),\n                Button::make('".$s('送出', 'Send')."')->type('submit')->color('primary'),\n            ]),\n        ])->action('/contact'),\n    ]);\n\nreturn view('page', ['page' => \$page]);\n```\n\n";
    $md .= $s('在 Blade 裡輸出：', 'Echo it in Blade:')."\n\n```blade\n{{ \$page }}\n```\n\n";
    $md .= "::: tip ".$s('命名空間', 'Namespace')."\n".$s(
        '本頁範例使用套件命名空間 `Cg\\ComponentFramework\\`（空白專案、Composer 安裝）。如果你直接在這個 repo 的原始碼裡開發，命名空間是 `App\\`，例如 `App\\Component\\Card\\Card`。',
        'Examples use the package namespace `Cg\\ComponentFramework\\` (starter project, Composer install). Inside this repository\'s source the namespace is `App\\`, e.g. `App\\Component\\Card\\Card`.'
    )."\n:::\n\n";

    $md .= '## '.$s('組合方式', 'How the pieces fit')."\n\n";
    $md .= "| ".$s('層級', 'Layer')." | ".$s('類別', 'Class')." | ".$s('用途', 'Purpose')." |\n|---|---|---|\n";
    $md .= "| Component | `Card`、`Button`… | ".$s('單一介面元件', 'A single UI element')." |\n";
    $md .= "| Schema | `Form`、`Entries`、`Actions` | ".$s('一組元件：表單（會輸出 `<form>`）、一般內容、動作列', 'A group of components: a form (renders `<form>`), plain entries, an action bar')." |\n";
    $md .= "| Page | `Page` | ".$s('一頁，由多個 Schema 組成', 'One page made of schemas')." |\n";
    $md .= "| Cluster | `Cluster` | ".$s('多個 Page 的群組（例如同一功能的多個分頁）', 'A group of pages (e.g. several views of one feature)')." |\n\n";
    $md .= $s('字串預設會被 HTML escape；只有傳入 `HtmlString` 或另一個元件時才視為可信的 HTML。', 'Strings are HTML-escaped by default; only an `HtmlString` or another component is treated as trusted HTML.')."\n\n";

    $md .= '## '.$s('全部元件', 'All components')."\n\n";

    foreach ($byCategory as $category => $items) {
        $title = $zh ? ComponentCategory::from($category)->label() : $categoryEn[$category];
        $md .= "### [{$title}](./{$category})\n\n".$categoryIntro[$category][$zh ? 0 : 1]."\n\n";
        $md .= '| '.$s('元件', 'Component').' | ID | '.$s('說明', 'Description')." |\n|---|---|---|\n";

        foreach ($items as $definition) {
            $short = (new ReflectionClass($definition->componentClass()))->getShortName();
            $anchor = strtolower($short);
            $md .= "| [{$short}](./{$category}#{$anchor}) | `{$definition->id()}` | ".$examples[$definition->id()][$lang]." |\n";
        }

        $md .= "\n";
    }

    $describeShared = function (array $methods, array $notes) use ($zh): string {
        $out = '';

        foreach ($notes as $name => [$zhNote, $enNote]) {
            if (isset($methods[$name])) {
                $out .= "- `{$methods[$name]}`：".($zh ? $zhNote : $enNote)."\n";
                unset($methods[$name]);
            }
        }

        if ($methods !== []) {
            $out .= "\n::: details ".($zh ? '其餘方法' : 'Other methods')."\n".implode("\n", array_map(fn ($m) => "- `{$m}`", $methods))."\n:::\n";
        }

        return $out."\n";
    };

    $node = baseMethods(Component::class, ['toHtml', 'render', 'toView', 'nodeType', 'attributesHtml', 'interactionAttributes', 'attributeTokens', 'withViewData']);
    $md .= '## '.$s('所有元件共用方法', 'Common methods')."\n\n";
    $md .= $describeShared($node, [
        'key' => ['穩定識別碼；同一層不可重複，Modal、Tabs 等元件靠它對應前端狀態。', 'Stable identifier; must be unique among siblings. Modals, tabs and similar use it for client state.'],
        'visible' => ['條件顯示，可傳 Closure。', 'Conditional rendering; accepts a Closure.'],
        'hidden' => ['visible 的反向。', 'The inverse of visible.'],
        'class' => ['加上根節點的 CSS class。', 'Adds CSS classes to the root element.'],
        'attributes' => ['設定根節點的 HTML 屬性。', 'Sets HTML attributes on the root element.'],
        'view' => ['換成自己的 Blade view（覆寫單一元件的 HTML）。', 'Swaps in your own Blade view (overrides one component\'s HTML).'],
        'renderObject' => ['把這個節點標成 renderBlade 物件並授權能力（例如 state:read）。', 'Marks the node as a renderBlade object and grants capabilities (e.g. state:read).'],
        'linker' => ['把這個節點綁到 Linker 元件。', 'Binds the node to a Linker component.'],
    ]);

    $action = baseMethods(Action::class);
    $action = array_diff_key($action, baseMethods(Component::class));
    $md .= '## '.$s('動作元件共用方法', 'Shared action methods')."\n\n";
    $md .= $s('適用：Button、Link、DropdownMenu。', 'Applies to Button, Link and DropdownMenu.')."\n\n";
    $md .= $describeShared($action, [
        'color' => ['顏色：neutral · primary · success · warning · danger · info。', 'Color: neutral · primary · success · warning · danger · info.'],
        'size' => ['大小：sm · md · lg。', 'Size: sm · md · lg.'],
        'variant' => ['樣式：solid · outline · ghost。', 'Style: solid · outline · ghost.'],
        'icon' => ['圖示，position 可為 before 或 after。', 'Icon; position is before or after.'],
        'iconOnly' => ['只顯示圖示，文字改給螢幕閱讀器。', 'Icon only; the label goes to screen readers.'],
        'disabled' => ['停用。', 'Disables the action.'],
        'opensModal' => ['按下時開啟指定 key 的 Modal／Drawer。', 'Opens the modal/drawer with that key.'],
        'closesModal' => ['按下時關閉指定 key 的 Modal／Drawer。', 'Closes the modal/drawer with that key.'],
        'stateSet' => ['按下時寫入前端狀態。', 'Writes a client state value on click.'],
        'stateToggle' => ['按下時切換布林前端狀態。', 'Toggles a boolean client state value on click.'],
        'linkerCall' => ['按下時呼叫 Linker 方法（可帶參數、確認對話框、防抖）。', 'Calls a Linker method on click (args, confirmation, debounce).'],
    ]);

    $field = baseMethods(Field::class);
    $field = array_diff_key($field, baseMethods(Component::class));
    $md .= '## '.$s('欄位元件共用方法', 'Shared field methods')."\n\n";
    $md .= $s('適用：所有「輸入欄位」分類的元件。第一個參數 `name` 就是送出的欄位名稱。', 'Applies to every component in Form Fields. The first argument, `name`, is the submitted field name.')."\n\n";
    $md .= $describeShared($field, [
        'label' => ['欄位標籤。', 'Field label.'],
        'helperText' => ['欄位下方的說明文字。', 'Helper text below the field.'],
        'error' => ['錯誤訊息；預設會自動讀取 Laravel 驗證錯誤。', 'Error message; Laravel validation errors are picked up automatically.'],
        'required' => ['必填。', 'Required.'],
        'disabled' => ['停用（不會送出）。', 'Disabled (not submitted).'],
        'readOnly' => ['唯讀（會送出）。', 'Read-only (still submitted).'],
        'id' => ['自訂 id；預設由 name 產生。', 'Custom id; derived from name by default.'],
        'state' => ['把值綁到前端狀態 key（renderBlade state）。', 'Binds the value to a client state key (renderBlade state).'],
        'live' => ['值改變時呼叫 Linker 方法（預設防抖 300ms）。', 'Calls a Linker method when the value changes (300 ms debounce by default).'],
    ]);

    $md .= '## '.$s('相關指令', 'Related commands')."\n\n```bash\nphp artisan component:list\nphp artisan component:list --json\n```\n\n";
    $md .= $s(
        '要新增自己的元件或覆寫內建元件，見空白專案 README 的「覆寫框架」。',
        'To add your own components or override built-in ones, see "Overriding the framework" in the starter README.'
    )."\n\n---\n\n<small>".$l['generated']."</small>\n";

    return $md;
}

// 進階 → API 字典
require __DIR__.'/api.php';

/* --------------------------------------------------------------------------
 * 寫檔 / 檢查
 * ----------------------------------------------------------------------- */

$stale = [];

// 原始碼註解切壞多位元組字元（例如正規式少了 /u）時，VitePress 只會默默顯示亂碼，在這裡擋下
$broken = array_keys(array_filter($outputs, fn (string $contents) => ! mb_check_encoding($contents, 'UTF-8')));

if ($broken !== []) {
    fwrite(STDERR, "產生的文件不是合法 UTF-8：\n  ".implode("\n  ", $broken)."\n");
    exit(1);
}

foreach ($outputs as $path => $contents) {
    $full = $root.'/'.$path;

    if ($check) {
        if (! is_file($full) || file_get_contents($full) !== $contents) {
            $stale[] = $path;
        }

        continue;
    }

    if (! is_dir(dirname($full))) {
        mkdir(dirname($full), 0755, true);
    }

    file_put_contents($full, $contents);
}

if ($check && $stale !== []) {
    fwrite(STDERR, "wiki 元件文件與程式不一致，請執行 php scripts/wiki-components/generate.php：\n  ".implode("\n  ", $stale)."\n");
    exit(1);
}

echo ($check ? '已驗證' : '已產生').' '.count($examples).' 個元件範例，'.count($outputs)." 個檔案。\n";
