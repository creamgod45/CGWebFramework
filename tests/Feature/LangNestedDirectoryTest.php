<?php

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Lang;

/*
|--------------------------------------------------------------------------
| Fixtures used by this file
|--------------------------------------------------------------------------
| lang/en.json                      -> "customer.index"
| lang/zh_TW.json                   -> "customer.index"
| lang/en/customer.php              -> 'index', 'mode' => ['edit' => ...]
| lang/en/admin.php                 -> 'title', 'customer' => ['title' => ...]
| lang/en/admin/customer.php        -> 'title', 'list', 'only_en', 'deep.nested.key'
| lang/zh_TW/admin/customer.php     -> same minus 'only_en'
| tests/Fixtures/lang/en/admin/customer.php -> 'title', 'extra_only'
| tests/Fixtures/lang/en.json       -> "admin/customer.title"
*/

it('reaches a nested directory only through a slash in the group segment', function () {
    // parseKey() takes segments[0] as the GROUP, so the group may contain "/".
    // FileLoader then requires "{lang_path}/{locale}/{group}.php".
    expect(__('admin/customer.title'))->toBe('Customer (from admin/customer.php)');
});

it('does not reach the nested directory with a plain dot', function () {
    // group = "admin", item = "customer.title" -> looked up INSIDE lang/en/admin.php,
    // never inside lang/en/admin/customer.php.
    expect(__('admin.customer.title'))->toBe('Customer (from admin.php array)');
});

it('keeps the sibling group file and the directory independent', function () {
    expect(__('admin.title'))->toBe('Admin area')
        ->and(__('admin/customer.title'))->not->toBe(__('admin.customer.title'));
});

it('supports unlimited nesting inside a directory group', function () {
    expect(__('admin/customer.deep.nested.key', ['thing' => 'value']))->toBe('Deep value');
});

it('resolves the directory group per locale', function () {
    App::setLocale('zh_TW');

    expect(__('admin/customer.title'))->toBe('客戶（來自 admin/customer.php）')
        ->and(__('admin/customer.list', ['count' => 3]))->toBe('3 位客戶');
});

it('falls back to the fallback locale for a key missing in the nested directory', function () {
    App::setLocale('zh_TW');

    // zh_TW/admin/customer.php has no 'only_en' -> falls back to en.
    expect(__('admin/customer.only_en'))->toBe('English only line');

    // Disabling the fallback returns the raw key instead.
    expect(Lang::get('admin/customer.only_en', [], 'zh_TW', false))
        ->toBe('admin/customer.only_en');
});

it('reports has() correctly for directory groups', function () {
    expect(Lang::has('admin/customer.title'))->toBeTrue()
        ->and(Lang::hasForLocale('admin/customer.only_en', 'zh_TW'))->toBeFalse()
        ->and(Lang::has('admin/customer.nope'))->toBeFalse();
});

it('returns the whole directory group as an array', function () {
    $all = Lang::get('admin/customer');

    expect($all)->toBeArray()
        ->and($all)->toHaveKeys(['title', 'list', 'only_en', 'deep'])
        ->and($all['deep']['nested']['key'])->toBe('Deep :thing'); // placeholders NOT replaced
});

it('checks the JSON bag BEFORE any group file', function () {
    // Translator::get() does load('*','*',$locale) and probes the JSON bag with the
    // RAW key first. Only on a miss does it parseKey() and hit the group files.
    // NOTE: addLines() writes into the GROUP bag, so it cannot be used here.
    Lang::setLoaded(['*' => ['*' => ['en' => [
        'admin/customer.title' => 'JSON bag wins',
        'customer.index' => 'JSON bag wins too',
    ]]]]);

    expect(__('admin/customer.title'))->toBe('JSON bag wins')
        ->and(__('customer.index'))->toBe('JSON bag wins too');
});

it('makes addPath register that root as a JSON path as well', function () {
    // loadJsonPaths() merges jsonPaths WITH paths, so tests/Fixtures/lang/en.json
    // is picked up by addPath() alone -- and JSON outranks every group file.
    Lang::addPath(base_path('tests/Fixtures/lang'));
    Lang::setLoaded([]);

    expect(__('admin/customer.title'))->toBe('Customer (from extra JSON path)');
});

it('merges group files from several lang roots with array_replace_recursive', function () {
    Lang::addPath(base_path('tests/Fixtures/lang'));
    Lang::setLoaded([]);

    // 'extra_only' exists only in the second root; 'list' only in the first.
    // Both survive -- the merge is recursive, not a replacement of the whole file.
    expect(__('admin/customer.extra_only'))->toBe('Only in the extra path')
        ->and(__('admin/customer.list', ['count' => 2]))->toBe('2 customers')
        ->and(Lang::get('admin/customer'))->toHaveKeys(['title', 'list', 'only_en', 'deep', 'extra_only']);
});

it('lets an extra JSON path beat every group file', function () {
    Lang::addJsonPath(base_path('tests/Fixtures/lang'));
    Lang::setLoaded([]);

    expect(__('admin/customer.title'))->toBe('Customer (from extra JSON path)');
});

it('applies placeholder casing rules inside directory groups', function () {
    Lang::addLines(['admin/customer.hi' => 'a :name b :Name c :NAME'], 'en');

    expect(__('admin/customer.hi', ['name' => 'ken']))->toBe('a ken b Ken c KEN');
});

it('detects missing keys through handleMissingKeysUsing', function () {
    $missing = [];
    Lang::handleMissingKeysUsing(function ($key) use (&$missing) {
        $missing[] = $key;
    });

    __('admin/customer.does_not_exist');
    __('admin/nope.title');

    expect($missing)->toBe(['admin/customer.does_not_exist', 'admin/nope.title']);

    Lang::handleMissingKeysUsing(null);
});

it('supports directory groups under a vendor namespace', function () {
    Lang::addNamespace('courier', base_path('tests/Fixtures/lang'));

    expect(__('courier::admin/customer.extra_only'))->toBe('Only in the extra path');
});

it('supports trans_choice on a directory group', function () {
    Lang::addLines([
        'admin/customer.rows' => '{0} none|{1} one customer|[2,*] :count customers',
    ], 'en');

    expect(trans_choice('admin/customer.rows', 0))->toBe('none')
        ->and(trans_choice('admin/customer.rows', 1))->toBe('one customer')
        ->and(trans_choice('admin/customer.rows', 5))->toBe('5 customers');
});

it('renders a directory group from Blade', function () {
    $rendered = Blade::render("@lang('admin/customer.title')");

    expect($rendered)->toBe('Customer (from admin/customer.php)');
})->skip(fn () => ! class_exists(\Illuminate\Support\Facades\Blade::class));
