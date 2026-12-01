<?php

/*
 * 「進階 → API 字典」：由 generate.php 載入，把頁面加進 $outputs。
 *
 * 全部從反射產生：類別、繼承、介面、常數（可用選項值）、每個公開方法的參數、預設值與回傳型別。
 * 方法的 docblock 若有一句說明，會一併列出（原始碼註解，可能是中文或英文）。
 *
 * 可用變數（來自 generate.php）：$definitions、$outputs、$categoryEn、signature()、shortType()、PACKAGE_NS。
 */

use App\Cluster\Cluster;
use App\Component\Action\Action;
use App\Component\Catalog\ComponentCatalog;
use App\Component\Catalog\ComponentCategory;
use App\Component\Catalog\ComponentDefinition;
use App\Component\Chart\ChartDriverManager;
use App\Component\Component;
use App\Component\Contracts\ActionComponent;
use App\Component\Contracts\FieldComponent;
use App\Component\Contracts\RenderableNode;
use App\Component\Contracts\RequiresMultipart;
use App\Component\Field\Field;
use App\Component\Node;
use App\Page\Page;
use App\Schema\Actions;
use App\Schema\Entries;
use App\Schema\Form;
use App\Schema\Schema;

/* ---------------------------------------------------------------- 收集類別 */

$catalogClasses = [];

foreach ($definitions as $definition) {
    $catalogClasses[$definition->componentClass()] = $definition;
}

$core = [
    Node::class, Component::class, Action::class, Field::class,
    RenderableNode::class, ActionComponent::class, FieldComponent::class, RequiresMultipart::class,
    Schema::class, Form::class, Entries::class, Actions::class, Page::class, Cluster::class,
    ComponentCatalog::class, ComponentDefinition::class, ComponentCategory::class, ChartDriverManager::class,
];

$helpers = [];

foreach (glob(app_path('Component/*/*.php')) as $file) {
    $class = 'App\\Component\\'.basename(dirname($file)).'\\'.basename($file, '.php');

    if (! class_exists($class) || isset($catalogClasses[$class]) || basename(dirname($file)) === 'Catalog') {
        continue;
    }

    $reflection = new ReflectionClass($class);

    if (! $reflection->isAbstract() && $reflection->hasMethod('make') && $reflection->getMethod('make')->isStatic()) {
        $helpers[] = $class;
    }
}

$components = array_keys($catalogClasses);
$sortByShort = fn (array $classes) => array_values(collect($classes)->sortBy(fn ($c) => (new ReflectionClass($c))->getShortName(), SORT_NATURAL | SORT_FLAG_CASE)->all());
$components = $sortByShort($components);
$helpers = $sortByShort($helpers);

/** 頁面 slug => 類別清單 */
$apiPages = ['core' => $core, 'components' => $components, 'helpers' => $helpers];

/** 類別 => [頁面, 錨點] */
$apiLocation = [];

foreach ($apiPages as $page => $classes) {
    foreach ($classes as $class) {
        $apiLocation[$class] = [$page, strtolower((new ReflectionClass($class))->getShortName())];
    }
}

$anchors = array_count_values(array_map(fn ($l) => $l[0].'#'.$l[1], $apiLocation));
foreach ($anchors as $anchor => $count) {
    if ($count > 1) {
        throw new RuntimeException("API 字典錨點重複：{$anchor}");
    }
}

/* ---------------------------------------------------------------- 工具 */

function packageName(string $class): string
{
    return str_starts_with($class, 'App\\') ? PACKAGE_NS.substr($class, 4) : $class;
}

function returnType(ReflectionMethod $method): string
{
    $type = $method->getReturnType();

    return $type === null ? '—' : shortType((string) $type);
}

function docSummary(ReflectionMethod|ReflectionClass $reflection): ?string
{
    $doc = $reflection->getDocComment();

    if ($doc === false) {
        return null;
    }

    $lines = [];

    foreach (preg_split('/\R/u', $doc) as $line) {
        $line = trim(preg_replace('#^\s*(/\*\*|\*/|\*)\s?#u', '', $line));

        if ($line === '' && $lines !== []) {
            break;
        }

        if (str_starts_with($line, '@')) {
            break;
        }

        if ($line !== '' && $line !== '/') {
            $lines[] = rtrim($line, '*/ ');
        }
    }

    $summary = trim(implode(' ', $lines));

    return $summary === '' ? null : str_replace('|', '\\|', $summary);
}

/** 使用者看得到的公開方法（跳過魔術方法與內部方法） */
function publicMethods(ReflectionClass $reflection): array
{
    $methods = [];

    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        $name = $method->getName();

        if (str_starts_with($name, '__') || in_array($name, ['cases', 'from', 'tryFrom'], true)) {
            continue;
        }

        $methods[$name] = $method;
    }

    ksort($methods, SORT_NATURAL | SORT_FLAG_CASE);

    return $methods;
}

function mdCode(string $text): string
{
    return '`'.str_replace('|', '\\|', $text).'`';
}

/* ---------------------------------------------------------------- 文字 */

$at = [
    'zh' => [
        'title' => 'API 字典', 'core' => '核心類別', 'components' => '元件類別', 'helpers' => '輔助節點', 'methods' => '方法索引',
        'class' => '類別', 'kind' => '種類', 'page' => '所在頁面', 'extends' => '繼承', 'implements' => '實作',
        'category' => '分類', 'id' => 'Catalog ID', 'view' => 'View', 'constants' => '常數（可用選項值）',
        'method' => '方法', 'params' => '參數', 'returns' => '回傳', 'note' => '說明',
        'own' => '本類別的方法', 'inherited' => '繼承來的方法', 'static' => '靜態',
        'from' => '來自', 'usage' => '用法與範例', 'cases' => '列舉值',
        'interface' => '介面', 'enum' => '列舉', 'abstract' => '抽象類別', 'final' => 'final 類別', 'concrete' => '類別',
        'methodIndexIntro' => '依方法名稱 A–Z 排列，列出有這個方法的類別。同名方法在不同類別的參數可能不同，點進類別看完整簽名。',
        'generated' => '這一頁由 `scripts/wiki-components/generate.php` 從原始碼反射產生，請勿手動修改。',
    ],
    'en' => [
        'title' => 'API Dictionary', 'core' => 'Core Classes', 'components' => 'Component Classes', 'helpers' => 'Helper Nodes', 'methods' => 'Method Index',
        'class' => 'Class', 'kind' => 'Kind', 'page' => 'Page', 'extends' => 'Extends', 'implements' => 'Implements',
        'category' => 'Category', 'id' => 'Catalog ID', 'view' => 'View', 'constants' => 'Constants (allowed values)',
        'method' => 'Method', 'params' => 'Parameters', 'returns' => 'Returns', 'note' => 'Notes',
        'own' => 'Methods', 'inherited' => 'Inherited methods', 'static' => 'static',
        'from' => 'from', 'usage' => 'Usage & example', 'cases' => 'Cases',
        'interface' => 'interface', 'enum' => 'enum', 'abstract' => 'abstract class', 'final' => 'final class', 'concrete' => 'class',
        'methodIndexIntro' => 'Methods A–Z with the classes that define them. Parameters can differ between classes; open the class for the full signature.',
        'generated' => 'Generated from source by `scripts/wiki-components/generate.php` via reflection. Do not edit by hand.',
    ],
];

/* ---------------------------------------------------------------- 類別條目 */

$link = function (string $class, string $fromPage) use ($apiLocation): string {
    $short = (new ReflectionClass($class))->getShortName();

    if (! isset($apiLocation[$class])) {
        return mdCode($short);
    }

    [$page, $anchor] = $apiLocation[$class];
    $href = ($page === $fromPage ? '' : "./{$page}")."#{$anchor}";

    return "[`{$short}`]({$href})";
};

$entry = function (string $class, string $page, string $lang) use ($at, $link, $catalogClasses, $categoryEn): string {
    $l = $at[$lang];
    $r = new ReflectionClass($class);
    $short = $r->getShortName();

    $kind = match (true) {
        $r->isInterface() => $l['interface'],
        $r->isEnum() => $l['enum'],
        $r->isAbstract() => $l['abstract'],
        $r->isFinal() => $l['final'],
        default => $l['concrete'],
    };

    $md = "### {$short}\n\n";
    $md .= '<Badge type="info" text="'.$kind.'" />';

    if ($r->isFinal() && ! $r->isEnum()) {
        $md .= ' <Badge type="warning" text="'.($lang === 'zh' ? '不可繼承' : 'not extendable').'" />';
    }

    $md .= "\n\n`".packageName($class)."`\n\n";

    if ($summary = docSummary($r)) {
        $md .= "> {$summary}\n\n";
    }

    $facts = [];

    if ($parent = $r->getParentClass()) {
        $chain = [];
        for ($p = $parent; $p; $p = $p->getParentClass()) {
            $chain[] = $link($p->getName(), $page);
        }
        $facts[] = '**'.$l['extends'].'**：'.implode(' → ', $chain);
    }

    $interfaces = array_filter($r->getInterfaceNames(), fn ($i) => ! str_starts_with($i, 'Stringable') && ! str_starts_with($i, 'UnitEnum') && ! str_starts_with($i, 'BackedEnum'));
    if ($interfaces !== []) {
        $facts[] = '**'.$l['implements'].'**：'.implode('、', array_map(fn ($i) => $link($i, $page), $interfaces));
    }

    if (isset($catalogClasses[$class])) {
        $definition = $catalogClasses[$class];
        $category = $definition->category()->value;
        $label = $lang === 'zh' ? $definition->category()->label() : $categoryEn[$category];
        // 相對路徑在各自語系內：/advanced/api/x → /components/，/en/advanced/api/x → /en/components/
        $usage = '../../components/'.$category.'#'.strtolower($short);
        $facts[] = '**'.$l['id'].'**：`'.$definition->id().'`';
        $facts[] = '**'.$l['category'].'**：'.$label;
        $facts[] = "[{$l['usage']} →]({$usage})";
    }

    if ($r->hasProperty('view') && ! $r->isAbstract() && ! $r->isInterface()) {
        $default = $r->getProperty('view')->getDefaultValue();
        if (is_string($default) && $default !== '') {
            $facts[] = '**'.$l['view'].'**：`'.$default.'`';
        }
    }

    if ($facts !== []) {
        $md .= implode(' · ', $facts)."\n\n";
    }

    if ($r->isEnum()) {
        $md .= '**'.$l['cases']."**：".implode(' · ', array_map(fn ($c) => '`'.$c->name.'` = `'.$c->value.'`', $class::cases()))."\n\n";
    }

    $constants = array_filter($r->getReflectionConstants(), fn ($c) => $c->isPublic() && is_array($c->getValue()) && array_is_list($c->getValue()) && ! $r->isEnum());
    if ($constants !== []) {
        $md .= '**'.$l['constants']."**\n\n";
        foreach ($constants as $constant) {
            $values = array_map(fn ($v) => is_string($v) ? $v : json_encode($v), $constant->getValue());
            if (count($values) > 16) {
                $values = array_merge(array_slice($values, 0, 16), ['…']);
            }
            $md .= '- `'.$constant->getName().'`：'.implode(' · ', array_map(fn ($v) => '`'.str_replace('\\', '\\\\', $v).'`', $values))."\n";
        }
        $md .= "\n";
    }

    $own = [];
    $inherited = [];

    foreach (publicMethods($r) as $name => $method) {
        $declaring = $method->getDeclaringClass();

        // trait 的方法算宣告在使用它的類別上；只有父類別的才算繼承。
        // make() 是建構入口，即使繼承自父類別也列在本類別的表格裡。
        if ($name === 'make' || $declaring->getName() === $class || ! $r->getParentClass() || ! $r->getParentClass()->hasMethod($name)) {
            $own[$name] = $method;
        } else {
            $inherited[$declaring->getName()][] = $name;
        }
    }

    if ($own !== []) {
        // 只有至少一個方法有原始碼註解時才出現「說明」欄
        $withNotes = array_filter(array_map('docSummary', $own)) !== [];
        $md .= '| '.$l['method'].' | '.$l['returns'].($withNotes ? ' | '.$l['note'] : '')." |\n";
        $md .= $withNotes ? "|---|---|---|\n" : "|---|---|\n";

        foreach ($own as $method) {
            $prefix = $method->isStatic() ? 'static ' : '';
            $md .= '| '.mdCode($prefix.signature($method)).' | '.mdCode(returnType($method));
            $md .= ($withNotes ? ' | '.(docSummary($method) ?? '') : '')." |\n";
        }

        $md .= "\n";
    }

    if ($inherited !== []) {
        $parts = [];
        foreach ($inherited as $from => $names) {
            sort($names, SORT_NATURAL | SORT_FLAG_CASE);
            $parts[] = $l['from'].' '.$link($from, $page).'：'.implode(' ', array_map(fn ($n) => "`{$n}`", $names));
        }
        $md .= '::: details '.$l['inherited'].' ('.array_sum(array_map('count', $inherited)).")\n".implode("\n\n", $parts)."\n:::\n\n";
    }

    return $md;
};

/* ---------------------------------------------------------------- 頁面 */

foreach (['zh' => 'wiki/advanced/api', 'en' => 'wiki/en/advanced/api'] as $lang => $dir) {
    $l = $at[$lang];
    $zh = $lang === 'zh';

    // 各類別頁
    foreach ($apiPages as $page => $classes) {
        $intro = match ($page) {
            'core' => $zh
                ? '所有元件共同的基底（Node → Component → Action／Field）、四個契約介面、Schema／Page／Cluster 組合層，以及 Catalog 與圖表驅動兩個擴充點。'
                : 'The shared base (Node → Component → Action/Field), the four contracts, the Schema/Page/Cluster composition layer, and the Catalog and chart-driver extension points.',
            'components' => $zh
                ? 'Catalog 中公開的 '.count($classes).' 個頂層元件，依類別名稱 A–Z 排列。每個條目只列本類別的方法；繼承自 Component／Action／Field 的方法收在摺疊區塊裡。'
                : 'The '.count($classes).' public top-level components in the Catalog, A–Z. Each entry lists its own methods; methods inherited from Component/Action/Field are collapsed.',
            'helpers' => $zh
                ? '只能放在特定元件裡的子節點，例如 Table 的 `Column`、Tabs 的 `Tab`。它們不在 Catalog 裡，也不能單獨使用。'
                : 'Child nodes that only live inside a specific component, such as `Column` for Table or `Tab` for Tabs. They are not in the Catalog and cannot be used alone.',
        };

        $md = '# '.$l[$page]."\n\n".$intro."\n\n";

        if ($page === 'components') {
            $md .= "::: tip\n".($zh
                ? '想看可以直接複製的範例，請到[元件總覽](../../components/)。這裡是完整的方法簽名字典。'
                : 'For copy-paste examples, see [Components](../../components/). This page is the full signature dictionary.')."\n:::\n\n";
        }

        foreach ($classes as $class) {
            $md .= $entry($class, $page, $lang);
        }

        $md .= "---\n\n<small>".$l['generated']."</small>\n";
        $outputs["{$dir}/{$page}.md"] = $md;
    }

    // 方法索引
    $index = [];
    foreach ($apiLocation as $class => [$page]) {
        foreach (publicMethods(new ReflectionClass($class)) as $name => $method) {
            if ($method->getDeclaringClass()->getName() === $class
                || ! (new ReflectionClass($class))->getParentClass()
                || ! (new ReflectionClass($class))->getParentClass()->hasMethod($name)) {
                $index[$name][] = $class;
            }
        }
    }
    uksort($index, fn ($a, $b) => strnatcasecmp($a, $b));

    $md = '# '.$l['methods']."\n\n".$l['methodIndexIntro']."\n\n";
    $letters = [];
    foreach ($index as $name => $classes) {
        $letters[strtoupper($name[0])][$name] = $classes;
    }

    $md .= implode(' · ', array_map(fn ($letter) => "[{$letter}](#".strtolower($letter).')', array_keys($letters)))."\n\n";

    foreach ($letters as $letter => $methods) {
        $md .= "## {$letter}\n\n| ".$l['method'].' | '.$l['class']." |\n|---|---|\n";
        foreach ($methods as $name => $classes) {
            $classes = $sortByShort(array_unique($classes));
            $md .= "| `{$name}()` | ".implode(' ', array_map(fn ($c) => $link($c, 'methods'), $classes))." |\n";
        }
        $md .= "\n";
    }

    $md .= "---\n\n<small>".$l['generated']."</small>\n";
    $outputs["{$dir}/methods.md"] = $md;

    // 字典首頁
    $md = '# '.$l['title']."\n\n";
    $md .= $zh
        ? "cg-components 全部公開類別與方法的完整清單：參數型別、預設值、回傳型別、可用選項值與繼承關係。內容直接從原始碼反射產生，和程式永遠一致。\n\n"
        : "Every public class and method in cg-components: parameter types, defaults, return types, allowed values and inheritance. Generated from source by reflection, so it always matches the code.\n\n";

    $md .= '## '.($zh ? '怎麼讀' : 'How to read it')."\n\n";
    $md .= $zh
        ? "- **方法簽名**照 PHP 寫法：`color(string \$color)`。有預設值的參數可以省略。\n- 回傳 `static` 的方法可以串接（fluent），例如 `Button::make('儲存')->color('primary')->size('lg')`。\n- **常數**列出某個方法接受的值，例如 `COLORS` 就是 `color()` 可以傳的值；傳其他值會丟 `InvalidArgumentException`。\n- 型別裡的 `Closure` 表示可以傳一個函式，渲染時才求值。\n- 標示「不可繼承」的是 `final` 類別：不能用子類別覆寫，請改用 config 或它提供的註冊方法擴充。\n- 命名空間以套件為準（`Cg\\ComponentFramework\\`）；在本 repo 原始碼裡是 `App\\`。\n\n"
        : "- **Signatures** use PHP syntax: `color(string \$color)`. Parameters with defaults are optional.\n- Methods returning `static` chain fluently, e.g. `Button::make('Save')->color('primary')->size('lg')`.\n- **Constants** list the values a method accepts; `COLORS` is what `color()` takes. Anything else throws `InvalidArgumentException`.\n- `Closure` in a type means you can pass a function that is evaluated at render time.\n- Classes marked \"not extendable\" are `final`: extend them through config or their register methods instead of subclassing.\n- Namespaces are the package ones (`Cg\\ComponentFramework\\`); inside this repository's source they are `App\\`.\n\n";

    $md .= '## '.($zh ? '分頁' : 'Pages')."\n\n| ".($zh ? '頁面' : 'Page').' | '.($zh ? '內容' : 'Contents')." |\n|---|---|\n";
    $md .= "| [{$l['core']}](./core) | ".count($core).($zh ? ' 個：基底、契約、Schema／Page／Cluster、Catalog、圖表驅動' : ': base classes, contracts, Schema/Page/Cluster, Catalog, chart drivers')." |\n";
    $md .= "| [{$l['components']}](./components) | ".count($components).($zh ? ' 個 Catalog 公開元件' : ' public Catalog components')." |\n";
    $md .= "| [{$l['helpers']}](./helpers) | ".count($helpers).($zh ? ' 個輔助節點（Column、Tab、Step…）' : ' helper nodes (Column, Tab, Step…)')." |\n";
    $md .= "| [{$l['methods']}](./methods) | ".count($index).($zh ? ' 個方法名稱 A–Z' : ' method names A–Z')." |\n\n";

    $md .= '## '.($zh ? '類別索引 A–Z' : 'Class index A–Z')."\n\n| ".$l['class'].' | '.$l['kind'].' | '.$l['page']." |\n|---|---|---|\n";
    $all = $sortByShort(array_keys($apiLocation));
    foreach ($all as $class) {
        [$page] = $apiLocation[$class];
        $r = new ReflectionClass($class);
        $kind = match (true) {
            $r->isInterface() => $l['interface'], $r->isEnum() => $l['enum'], $r->isAbstract() => $l['abstract'],
            $r->isFinal() => $l['final'], default => $l['concrete'],
        };
        $md .= '| '.$link($class, 'index').' | '.$kind.' | '.$l[$page]." |\n";
    }

    $md .= "\n---\n\n<small>".$l['generated']."</small>\n";
    $outputs["{$dir}/index.md"] = $md;
}
