<?php

namespace App\Support\FileDrop;

use App\Enums\FileDropBehavior;
use App\Enums\FileDropLayout;
use Closure;
use Illuminate\Support\Str;

/**
 * FileDrop 的設定器。
 *
 *   fileDrop('avatar', function (FileDropBuilder $d) {
 *       $d->multiple(4)
 *         ->layout('grid')
 *         ->manual()                       // 按下上傳才傳
 *         ->accept('image/*', 'video/mp4')
 *         ->maxSize('20MB')
 *         ->chunk('2MB')
 *         ->thumbnail(240, 240, 'cover')
 *         ->preview(image: true, video: true, audio: true)
 *         ->animate(false)
 *         ->retry(times: 3, backoff: 800)
 *         ->existing($file->all())         // 載入伺服器已列管的檔案
 *         ->on('complete', 'window.dispatchEvent(new Event("done"))');
 *   });
 *
 * toArray() 的結果會被 json_encode 進 <script type="application/json">，
 * 前端不從 window 讀任何東西。
 */
class FileDropBuilder
{
    protected string $id;

    protected FileDropLayout $layout = FileDropLayout::FILEPOND;

    protected FileDropBehavior $behavior = FileDropBehavior::AUTO;

    protected bool $multiple = false;

    protected int $maxFiles = 1;

    protected int $maxSize = 10485760;      // 10MB

    protected int $chunkSize = 1048576;     // 1MB

    protected int $concurrency = 1;

    protected array $accept = [];

    protected array $preview = ['image' => true, 'video' => true, 'audio' => true];

    protected array $thumbnail = ['width' => 160, 'height' => 160, 'fit' => 'cover'];

    protected bool $animate = true;

    /** true | false | 'auto'（滿了自動收起） */
    protected bool|string $dropzone = true;

    /**
     * 允許使用者改「顯示名稱」。
     *
     * 伺服器存的檔名是隨機字串，顯示名稱是另一個欄位（file.original_name）。
     * 這個開關控制的是後者能不能改，不影響實際存檔。
     */
    protected bool $rename = true;

    /** 有沒有明確呼叫過 rename()，用來判斷 tag 版型要不要套預設值 */
    protected bool $renameExplicit = false;

    protected bool $probe = true;           // 上傳前先問伺服器忙不忙

    protected array $retry = ['times' => 3, 'backoff' => 600];

    protected array $existing = [];

    /** 既有檔案被本地移除時要送出的欄位名稱 */
    protected ?string $removedField = null;

    protected ?string $template = null;

    /**
     * 擋住所屬 form 的送出。
     *
     *   'strict'  上傳中 / 待上傳 / 失敗 / 已取消 任一存在就擋
     *   'pending' 只擋「還沒完成」的（上傳中、待上傳），失敗與取消放行
     *   false     不擋
     */
    protected string|false $guard = 'strict';

    protected array $hooks = [];

    protected array $extra = [];

    public function __construct(protected string $name)
    {
        $this->id = 'fd-'.Str::random(8);
    }

    /* -------------------------------------------------------------- */
    /* 基本                                                            */
    /* -------------------------------------------------------------- */

    public function id(string $id): static
    {
        $this->id = $id;

        return $this;
    }

    /** 允許多檔；$max 同時也是佇列上限 */
    public function multiple(int $max = 10): static
    {
        $this->multiple = true;
        $this->maxFiles = max(1, $max);

        return $this;
    }

    public function single(): static
    {
        $this->multiple = false;
        $this->maxFiles = 1;

        return $this;
    }

    public function layout(string|FileDropLayout $layout): static
    {
        $this->layout = FileDropLayout::coerce($layout);

        return $this;
    }
    /**
     * 自訂版型的 HTML 樣板；會自動把 layout 切成 custom。
     *
     * $html 會原樣輸出（blade 端是 {!! !!}），所以只接受開發者寫死的
     * 字串。把使用者輸入傳進來等同開一個 stored XSS。
     */
    public function template(string $html): static
    {
        $this->template = $html;
        $this->layout = FileDropLayout::CUSTOM;

        return $this;
    }

    public function auto(): static
    {
        $this->behavior = FileDropBehavior::AUTO;

        return $this;
    }

    public function manual(): static
    {
        $this->behavior = FileDropBehavior::MANUAL;

        return $this;
    }

    /* -------------------------------------------------------------- */
    /* 驗證                                                            */
    /* -------------------------------------------------------------- */

    /** accept('image/*', '.pdf', 'video/mp4') */
    public function accept(string ...$patterns): static
    {
        $this->accept = array_values(array_unique(array_merge($this->accept, $patterns)));

        return $this;
    }

    /** maxSize('20MB') 或 maxSize(20971520) */
    public function maxSize(string|int $size): static
    {
        $this->maxSize = self::bytes($size);

        return $this;
    }

    public function chunk(string|int $size): static
    {
        // 太小會讓請求數爆炸，太大失去分塊意義
        $this->chunkSize = max(65536, self::bytes($size));

        return $this;
    }

    /** 同時進行的上傳數。>1 時分塊仍是循序的，只是多個檔案並行 */
    public function concurrency(int $count): static
    {
        $this->concurrency = max(1, min(6, $count));

        return $this;
    }

    /* -------------------------------------------------------------- */
    /* 外觀                                                            */
    /* -------------------------------------------------------------- */

    public function preview(bool $image = true, bool $video = true, bool $audio = true): static
    {
        $this->preview = ['image' => $image, 'video' => $video, 'audio' => $audio];

        return $this;
    }

    /** $fit: cover | contain */
    public function thumbnail(int $width, int $height, string $fit = 'cover'): static
    {
        $this->thumbnail = [
            'width' => max(16, $width),
            'height' => max(16, $height),
            'fit' => in_array($fit, ['cover', 'contain'], true) ? $fit : 'cover',
        ];

        return $this;
    }

    public function animate(bool $animate = true): static
    {
        $this->animate = $animate;

        return $this;
    }

    /**
     * 拖放區的顯示方式。
     *
     *   dropzone(true)     一直顯示（預設）
     *   dropzone('auto')   達到 maxFiles 就自動收起，移除檔案後再出現
     *   dropzone(false)    不顯示，只留一顆「選擇檔案」按鈕
     *
     * 收起 / 不顯示時，拖放仍然有效 —— 監聽會落在整個元件容器上，
     * 使用者把檔案拖到清單區域一樣收得到。
     */
    public function dropzone(bool|string $mode = true): static
    {
        $this->dropzone = $mode === 'auto' ? 'auto' : (bool) $mode;

        return $this;
    }

    public function withoutDropzone(): static
    {
        return $this->dropzone(false);
    }

    /**
     * 顯示名稱可否編輯。關掉時檔名渲染成純文字，不再是 input。
     *
     * tag 版型建議關掉 —— chip 太小，而且那個情境下使用者不會想改名。
     */
    public function rename(bool $enabled = true): static
    {
        $this->rename = $enabled;
        $this->renameExplicit = true;

        return $this;
    }

    public function withoutRename(): static
    {
        return $this->rename(false);
    }

    /* -------------------------------------------------------------- */
    /* 行為                                                            */
    /* -------------------------------------------------------------- */

    public function retry(int $times = 3, int $backoff = 600): static
    {
        $this->retry = ['times' => max(0, $times), 'backoff' => max(0, $backoff)];

        return $this;
    }

    /** 每個分塊前先問伺服器狀態，忙碌時退讓 */
    public function probe(bool $probe = true): static
    {
        $this->probe = $probe;

        return $this;
    }

    /**
     * 擋住所屬 form 的送出，避免上傳還沒結束就把表單送出去。
     *
     *   guard()            預設 strict：上傳中 / 待上傳 / 失敗 / 已取消都擋
     *   guard('pending')   只擋還沒完成的，失敗與取消放行
     *   guard(false)       不擋
     *
     * 攔截點是 form 的 submit 事件（capture 階段），所以原生送出、
     * x-forms.submit 的 submit 屬性、以及 CGEvent 的 handle() 都擋得到。
     */
    public function guard(string|bool $mode = 'strict'): static
    {
        $this->guard = $mode === false
            ? false
            : (in_array($mode, ['strict', 'pending'], true) ? $mode : 'strict');

        return $this;
    }

    public function unguarded(): static
    {
        return $this->guard(false);
    }

    /**
     * 載入伺服器已列管的檔案。
     *
     * 每一筆需要 id / name / size / mime / url；name 是「顯示名稱」，
     * 伺服器實際存的檔名通常是亂碼，不該直接給使用者看。
     */
    public function existing(iterable $files): static
    {
        foreach ($files as $file) {
            $this->existing[] = is_array($file) ? $file : [
                'id' => $file->id ?? null,
                'name' => $file->original_name ?? $file->filename ?? '',
                'size' => (int) ($file->size ?? 0),
                'mime' => $file->mime_type ?? '',
                'url' => $file->url ?? null,
            ];
        }

        return $this;
    }

    /**
     * 既有檔案被移除時，要送給表單的欄位名稱。
     *
     * 用於「這筆資料不是獨立的 File 記錄」的情境 —— 例如使用者頭像存在
     * users.avatar，沒有 file 資料列可刪。這種項目在 existing() 裡 id 給 null，
     * 前端就只做本地移除，並在表單裡放一個 <input name="{$field}" value="1">，
     * 由 controller 決定實際怎麼刪。
     */
    public function removedField(string $field): static
    {
        $this->removedField = $field;

        return $this;
    }

    /**
     * 前端 hook。值是 JS 運算式字串，會被包成函式。
     *
     * 事件：added / validated / progress / complete / failed / removed / allDone
     */
    public function on(string $event, string $expression): static
    {
        $this->hooks[$event] = $expression;

        return $this;
    }

    /** 額外塞給前端的任意設定，自訂 uploader 用得到 */
    public function with(array $extra): static
    {
        $this->extra = array_merge($this->extra, $extra);

        return $this;
    }

    /** 換掉整個上傳實作，值是全域可取得的函式名稱 */
    public function uploader(string $factory): static
    {
        $this->extra['uploader'] = $factory;

        return $this;
    }

    /* -------------------------------------------------------------- */

    public static function make(string $name, Closure|array|null $config = null): static
    {
        $builder = new static($name);

        if ($config instanceof Closure) {
            $config($builder);
        } elseif (is_array($config)) {
            foreach ($config as $key => $value) {
                if (method_exists($builder, $key)) {
                    is_array($value) ? $builder->{$key}(...$value) : $builder->{$key}($value);
                }
            }
        }

        return $builder;
    }

    public function id_(): string
    {
        return $this->id;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'layout' => $this->layout->value,
            'behavior' => $this->behavior->value,
            'multiple' => $this->multiple,
            'maxFiles' => $this->maxFiles,
            'maxSize' => $this->maxSize,
            'chunkSize' => $this->chunkSize,
            'concurrency' => $this->concurrency,
            'accept' => $this->accept,
            'preview' => $this->preview,
            'thumbnail' => $this->thumbnail,
            'animate' => $this->animate,
            'dropzone' => $this->dropzone,
            // tag 版型預設關掉改名，chip 塞不下輸入框
            'rename' => $this->layout === FileDropLayout::TAG
                ? ($this->renameExplicit ? $this->rename : false)
                : $this->rename,
            'probe' => $this->probe,
            'guard' => $this->guard,
            'retry' => $this->retry,
            'existing' => $this->existing,
            'removedField' => $this->removedField,
            'template' => $this->template,
            'hooks' => $this->hooks,
            'extra' => $this->extra,
            'endpoints' => [
                'init' => route('filedrop.init'),
                'chunk' => route('filedrop.chunk'),
                'complete' => route('filedrop.complete'),
                'abort' => route('filedrop.abort'),
                'remove' => route('filedrop.remove'),
                'status' => route('filedrop.status'),
            ],
            'lang' => __('filedrop'),
        ];
    }

    /** '20MB' / '512KB' / 1048576 → bytes */
    public static function bytes(string|int $size): int
    {
        if (is_int($size)) {
            return max(0, $size);
        }

        if (! preg_match('/^\s*([\d.]+)\s*([KMGT]?B?)\s*$/i', $size, $m)) {
            return 0;
        }

        $units = ['' => 1, 'B' => 1, 'KB' => 1024, 'MB' => 1048576, 'GB' => 1073741824, 'TB' => 1099511627776];

        return (int) round(((float) $m[1]) * ($units[strtoupper($m[2])] ?? 1));
    }
}
