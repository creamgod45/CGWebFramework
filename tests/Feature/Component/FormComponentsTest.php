<?php

use App\Component\Checkbox\Checkbox;
use App\Component\FileUpload\FileUpload;
use App\Component\Label\Label;
use App\Component\RadioButton\RadioButton;
use App\Component\Select\Select;
use App\Component\TextArea\TextArea;
use App\Component\TextInput\TextInput;
use App\Schema\Form;
use Illuminate\Support\HtmlString;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

it('connects labels helper text and validation errors with accessible ids', function () {
    $errors = new ViewErrorBag;
    $errors->put('default', new MessageBag(['email' => ['Email 格式錯誤']]));
    session()->flash('errors', $errors);
    session()->flashInput(['email' => 'old@example.com']);

    $html = TextInput::make('email', '電子郵件')
        ->type('email')
        ->value('new@example.com')
        ->helperText('我們不會公開此資訊')
        ->required()
        ->autocomplete('email')
        ->toHtml();

    expect($html)
        ->toContain('for="cg-field-email"')
        ->toContain('id="cg-field-email"')
        ->toContain('value="old@example.com"')
        ->toContain('required=""')
        ->toContain('aria-invalid="true"')
        ->toContain('aria-describedby="cg-field-email-help cg-field-email-error"')
        ->toContain('Email 格式錯誤')
        ->toContain('我們不會公開此資訊');
});

it('keeps field structure protected while accepting control attributes', function () {
    $html = TextInput::make('quantity', '數量')
        ->type('number')
        ->min(1)
        ->max(10)
        ->step(1)
        ->attributes([
            'id' => 'cannot-override',
            'name' => 'cannot-override',
            'type' => 'hidden',
            'data-test' => 'quantity',
        ])
        ->toHtml();

    expect($html)
        ->toContain('id="cg-field-quantity"')
        ->toContain('name="quantity"')
        ->toContain('type="number"')
        ->toContain('min="1"')
        ->toContain('max="10"')
        ->toContain('data-test="quantity"')
        ->not->toContain('cannot-override')
        ->not->toContain('type="hidden"');
});

it('does not restore old input into password fields', function () {
    session()->flashInput(['password' => 'old-secret']);

    $html = TextInput::make('password', '密碼')
        ->type('password')
        ->value('explicit-secret')
        ->toHtml();

    expect($html)
        ->toContain('value="explicit-secret"')
        ->not->toContain('old-secret');
});

it('escapes textarea values and validates dimensions', function () {
    $html = TextArea::make('bio', '簡介')
        ->value('<script>alert(1)</script>')
        ->rows(6)
        ->minLength(10)
        ->maxLength(500)
        ->toHtml();

    expect($html)
        ->toContain('rows="6"')
        ->toContain('minlength="10"')
        ->toContain('maxlength="500"')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->not->toContain('<script>')
        ->and(fn () => TextArea::make('bio')->rows(0))
        ->toThrow(InvalidArgumentException::class, '正整數');
});

it('renders checkbox fallback values and old checked state', function () {
    session()->flashInput(['terms' => 'yes']);

    $html = Checkbox::make('terms', '我同意條款')
        ->value('yes')
        ->uncheckedValue('no')
        ->required()
        ->toHtml();

    expect($html)
        ->toContain('type="hidden" name="terms" value="no"')
        ->toContain('type="checkbox"')
        ->toContain('value="yes"')
        ->toContain('checked=""')
        ->toContain('for="cg-field-terms"');
});

it('gives radio choices stable unique ids and restores the selected value', function () {
    session()->flashInput(['status' => 'published']);

    $draft = RadioButton::make('status', 'draft', '草稿')->toHtml();
    $published = RadioButton::make('status', 'published', '發布')->toHtml();

    expect($draft)
        ->toContain('id="cg-field-status-draft"')
        ->not->toContain('checked=""')
        ->and($published)
        ->toContain('id="cg-field-status-published"')
        ->toContain('for="cg-field-status-published"')
        ->toContain('checked=""');
});

it('supports select placeholders option groups and multiple values', function () {
    $single = Select::make('country', '國家')
        ->placeholder('請選擇')
        ->options([
            '亞洲' => ['tw' => '台灣', 'jp' => '日本'],
            'us' => '美國',
        ])
        ->selected('jp')
        ->toHtml();

    $multiple = Select::make('roles', '角色')
        ->options(['admin' => '管理員', 'editor' => '編輯者'])
        ->selected(['admin', 'editor'])
        ->multiple()
        ->toHtml();

    expect($single)
        ->toContain('<optgroup label="亞洲">')
        ->toMatch('/value="jp" selected(?:="")?/')
        ->toContain('請選擇')
        ->and($multiple)
        ->toContain('name="roles[]"')
        ->toContain('multiple=""')
        ->toMatch('/value="admin" selected(?:="")?/')
        ->toMatch('/value="editor" selected(?:="")?/');
});

it('maps live fields to the existing linker protocol', function () {
    $html = TextInput::make('query', '搜尋')
        ->state('filters.query')
        ->live('search', debounce: 250)
        ->toHtml();

    preg_match('/data-linker-bind="([^"]+)"/', $html, $matches);
    $binding = json_decode(
        html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );

    expect($html)->toContain('data-state-bind="filters.query"')
        ->and($binding)->toBe([[
            'call' => 'search',
            'on' => 'input',
            'args' => 'query',
            'debounce' => 250,
            'prevent' => false,
        ]]);
});

it('renders method spoofing csrf multipart and native validation settings', function () {
    $html = Form::make([
        TextInput::make('title', '標題'),
    ])->method('PATCH')->action('/articles/1')->multipart()->novalidate()->toHtml();

    expect($html)
        ->toContain('method="POST"')
        ->toContain('action="/articles/1"')
        ->toContain('enctype="multipart/form-data"')
        ->toContain('novalidate')
        ->toContain('name="_token"')
        ->toContain('name="_method" value="PATCH"')
        ->toContain('data-component="text-input"')
        ->and(Form::make()->method('GET')->toHtml())
        ->toContain('method="GET"')
        ->not->toContain('name="_token"');
});

it('renders constrained native file uploads and automatically enables multipart forms', function () {
    $evaluations = 0;

    $html = Form::make([
        function () use (&$evaluations) {
            $evaluations++;

            return FileUpload::make('documents', '附件')
                ->accept(['.pdf', 'image/*', '.PDF'])
                ->multiple()
                ->capture('environment')
                ->maxFiles(5)
                ->maxSize(2048)
                ->required()
                ->helperText('最多五個檔案');
        },
    ])->csrf(false)->toHtml();

    expect($html)
        ->toContain('enctype="multipart/form-data"')
        ->toContain('data-component="file-upload"')
        ->toContain('type="file"')
        ->toContain('name="documents[]"')
        ->toContain('accept=".PDF,image/*"')
        ->toContain('multiple=""')
        ->toContain('capture="environment"')
        ->toContain('data-max-files="5"')
        ->toContain('data-max-size-kb="2048"')
        ->toContain('aria-describedby="cg-field-documents-help"')
        ->and($evaluations)->toBe(1);
});

it('allows explicitly disabling inferred multipart and validates file constraints', function () {
    $html = Form::make([
        FileUpload::make('avatar', '頭像')->imageOnly(),
    ])->multipart(false)->csrf(false)->toHtml();

    expect($html)
        ->toContain('accept="image/*"')
        ->not->toContain('enctype="multipart/form-data"')
        ->and(fn () => FileUpload::make('file')->accept('text/html; charset=utf-8'))
        ->toThrow(InvalidArgumentException::class, 'accept 類型不合法')
        ->and(fn () => FileUpload::make('file')->accept([123]))
        ->toThrow(InvalidArgumentException::class, '字串陣列')
        ->and(fn () => FileUpload::make('file')->capture('rear'))
        ->toThrow(InvalidArgumentException::class, 'capture')
        ->and(fn () => FileUpload::make('file')->maxFiles(0))
        ->toThrow(InvalidArgumentException::class, '正整數')
        ->and(fn () => FileUpload::make('file')->maxSize(-1))
        ->toThrow(InvalidArgumentException::class, '正整數');
});

it('escapes labels and rejects unsafe or invalid form definitions', function () {
    expect(Label::make('<標籤>', 'field')->toHtml())
        ->toContain('&lt;標籤&gt;')
        ->and(Label::make(new HtmlString('<strong>可信標籤</strong>'))->toHtml())
        ->toContain('<strong>可信標籤</strong>')
        ->and(fn () => TextInput::make('bad name'))
        ->toThrow(InvalidArgumentException::class, 'Field name 不合法')
        ->and(fn () => TextInput::make('field')->type('hidden'))
        ->toThrow(InvalidArgumentException::class, '不受支援')
        ->and(fn () => Form::make()->method('TRACE'))
        ->toThrow(InvalidArgumentException::class, 'Form method')
        ->and(fn () => Form::make()->action('javascript:alert(1)'))
        ->toThrow(InvalidArgumentException::class, 'Form action')
        ->and(fn () => Form::make()->action('mailto:admin@example.com'))
        ->toThrow(InvalidArgumentException::class, 'Form action');
});
