<?php

namespace Cg\ComponentFramework\Support\Linker;

use Cg\ComponentFramework\Http\LinkerComponents\LinkerComponent;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\VarDumper\Caster\ReflectionCaster;
use Symfony\Component\VarDumper\Cloner\Data;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;
use Symfony\Component\VarDumper\VarDumper;
use Throwable;

/**
 * Linker 呼叫期間的 dump() / dd() 收集器。
 *
 * 為什麼需要：Linker 回的是 JSON。Laravel 預設的 dump() 會把一整段 HTML
 * 直接 echo 到回應最前面，前端 response.json() 就解析失敗，只剩一句
 * 「Linker 回應不是有效 JSON」。dd() 更糟：送出 500 加上 exit，連 JSON 都沒有。
 *
 * 這裡在呼叫期間把 VarDumper 的 handler 換掉，輸出收進記憶體，
 * 最後放進 JSON 的 debug 欄位：
 *
 *   { ok, data, pipeline, debug: { head, dumps: [{ html, text, source, label }] } }
 *
 *   head   Symfony dump 的 <style>/<script>，整個回應只有一份
 *   html   Laravel 的除錯框（含來源檔案:行號），前端放進隔離的 iframe 顯示
 *   text   純文字版本，給 console 看
 *
 * 只有 APP_DEBUG=true 才會送出內容。正式環境照樣攔截（不能讓 HTML 弄壞 JSON），
 * 但只記一筆 warning，內容丟掉 —— dump 的變數很可能含個資。
 *
 * 狀態是 static：一個請求一次 start/stop，由 CaptureLinkerDumps middleware 配對。
 */
final class LinkerDumps
{
    /** 一次回應最多收幾筆。迴圈裡的 dump 不該把回應撐到好幾 MB */
    public const MAX_DUMPS = 50;

    private static bool $active = false;

    /** @var callable|null */
    private static $previousHandler = null;

    /** @var array<int, array{html: string, text: string, source: ?string, label: ?string}> */
    private static array $dumps = [];

    private static string $head = '';

    private static int $dropped = 0;

    private static int $calls = 0;

    private static ?VarCloner $cloner = null;

    private static ?LinkerHtmlDumper $htmlDumper = null;

    /** @var resource|null */
    private static $stream = null;

    private static bool $shutdownRegistered = false;

    /** @var array<int, callable> exit 時要補做的收尾（見 deferOnExit） */
    private static array $cleanups = [];

    private static int $cleanupSequence = 0;

    public static function active(): bool
    {
        return self::$active;
    }

    public static function start(): void
    {
        if (self::$active) {
            return;
        }

        self::reset();
        self::$active = true;
        self::$previousHandler = VarDumper::setHandler(
            static fn (mixed $value, ?string $label = null) => self::record($value, $label),
        );

        // 全域 dd() 最後是 exit(1)：finally 不會跑，只有 shutdown 來得及補上 JSON
        if (! self::$shutdownRegistered) {
            self::$shutdownRegistered = true;
            register_shutdown_function(static fn () => self::onShutdown());
        }
    }

    /**
     * 還原 handler，交出收到的內容。
     *
     * @return array{head: string, dumps: array<int, array{html: string, text: string, source: ?string, label: ?string}>, dropped: int, calls: int}
     */
    public static function stop(): array
    {
        if (! self::$active) {
            return ['head' => '', 'dumps' => [], 'dropped' => 0, 'calls' => 0];
        }

        VarDumper::setHandler(self::$previousHandler);

        $collected = [
            'head' => self::$head,
            'dumps' => self::$dumps,
            'dropped' => self::$dropped,
            'calls' => self::$calls,
        ];

        self::reset();

        return $collected;
    }

    /** VarDumper 的 handler。正式環境只計數，不 clone 變數 */
    public static function record(mixed $value, ?string $label = null): void
    {
        self::$calls++;

        if (! config('app.debug')) {
            return;
        }

        if (count(self::$dumps) >= self::MAX_DUMPS) {
            self::$dropped++;

            return;
        }

        $source = null;

        try {
            $data = self::cloner()->cloneVar($value);
            $source = self::source();

            $html = self::renderHtml($data);
            $text = self::renderText($data);
        } catch (Throwable $e) {
            // 除錯工具本身壞掉不能拖垮業務呼叫
            $html = '';
            $text = '(dump 失敗：'.$e->getMessage().')';
        }

        self::$dumps[] = [
            'html' => $html,
            'text' => $text,
            'source' => $source === null ? null : $source[1].($source[2] === null ? '' : ':'.$source[2]),
            'label' => $label,
        ];
    }

    /**
     * 把收到的內容放進 JSON 回應。不是 JSON 的回應（例如被轉址）原封不動。
     *
     * @param  array{head: string, dumps: array<int, mixed>, dropped: int, calls: int}  $collected
     */
    public static function attach(Response $response, array $collected): Response
    {
        if ($collected['calls'] === 0) {
            return $response;
        }

        if (! config('app.debug')) {
            self::warnProduction($collected['calls']);

            return $response;
        }

        if (! $response instanceof JsonResponse) {
            return $response;
        }

        $data = $response->getData(true);

        if (! is_array($data)) {
            return $response;
        }

        $data['debug'] = self::payload($collected);

        return $response->setData($data);
    }

    /**
     * @param  array{head: string, dumps: array<int, mixed>, dropped: int, calls: int}  $collected
     * @return array{head: string, dumps: array<int, mixed>, dropped: int}
     */
    public static function payload(array $collected): array
    {
        return [
            'head' => $collected['head'],
            'dumps' => $collected['dumps'],
            'dropped' => $collected['dropped'],
        ];
    }

    /**
     * 全域 dd() 走到 exit 之後才會到這裡。丟掉已經寫進緩衝區的東西，
     * 改送一份前端認得的 JSON：kind=debug，帶著 dd 之前收到的 dump。
     *
     * 沒有在收集（一般頁面、非 Linker 請求）就什麼都不做。
     */
    public static function onShutdown(): void
    {
        if (! self::$active) {
            return;
        }

        // 先收尾：exit 跳過了所有 finally，持有中的鎖要在這裡放掉，
        // 否則同一個 stateful 實例之後每次呼叫都是「忙碌中」直到鎖過期
        foreach (array_reverse(self::$cleanups) as $cleanup) {
            try {
                $cleanup();
            } catch (Throwable $e) {
                report($e);
            }
        }

        $collected = self::stop();

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $payload = LinkerResponse::halted()->toArray();

        if (config('app.debug')) {
            $payload['debug'] = self::payload($collected);
        } else {
            self::warnProduction($collected['calls']);
        }

        if (! headers_sent()) {
            // dd() 用 header('HTTP/1.1 500') 設了狀態，http_response_code() 蓋不掉，
            // 要用同一種寫法覆寫。這是刻意的中斷，不是例外
            header(($_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1').' 200 OK', true, 200);
            header('Content-Type: application/json');
            header_remove('Content-Length');
        }

        echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    /**
     * 登記一個「如果這次呼叫被全域 dd() 的 exit 打斷，要補做」的收尾。
     * 正常結束時呼叫端要用 forgetOnExit() 撤銷。沒有在收集時回 null、不登記。
     *
     *   $token = LinkerDumps::deferOnExit(fn () => $lock->release());
     *   try { ... } finally { LinkerDumps::forgetOnExit($token); }
     */
    public static function deferOnExit(callable $cleanup): ?int
    {
        if (! self::$active) {
            return null;
        }

        $token = ++self::$cleanupSequence;
        self::$cleanups[$token] = $cleanup;

        return $token;
    }

    public static function forgetOnExit(?int $token): void
    {
        if ($token !== null) {
            unset(self::$cleanups[$token]);
        }
    }

    /* -------------------------------------------------------------- */

    private static function reset(): void
    {
        self::$active = false;
        self::$previousHandler = null;
        self::$dumps = [];
        self::$head = '';
        self::$dropped = 0;
        self::$calls = 0;
        self::$htmlDumper = null;
        self::$cleanups = [];

        if (is_resource(self::$stream)) {
            fclose(self::$stream);
        }

        self::$stream = null;
    }

    private static function cloner(): VarCloner
    {
        if (self::$cloner === null) {
            self::$cloner = new VarCloner;
            self::$cloner->addCasters(ReflectionCaster::UNSET_CLOSURE_FILE_INFO);
        }

        return self::$cloner;
    }

    /**
     * 用 Laravel 自己的 HtmlDumper，畫面跟一般頁面的 dump() 一模一樣。
     *
     * 同一個請求共用同一個 dumper 與 stream：Symfony 只在 stream 第一次
     * 寫入時輸出 <style>/<script>，這段切出來放 head，每筆 dump 就不用重複帶。
     */
    private static function renderHtml(Data $data): string
    {
        if (self::$htmlDumper === null) {
            self::$stream = fopen('php://memory', 'w+b');
            self::$htmlDumper = new LinkerHtmlDumper(base_path(), (string) config('view.compiled'));
            self::$htmlDumper->setOutput(self::$stream);
        }

        $stream = self::$stream;
        $offset = (int) ftell($stream);

        self::$htmlDumper->dumpWithSource($data);

        fseek($stream, $offset);
        $chunk = (string) stream_get_contents($stream);
        fseek($stream, 0, SEEK_END);

        $start = strpos($chunk, '<pre class=sf-dump');

        if ($start !== false && $start > 0) {
            self::$head .= substr($chunk, 0, $start);
            $chunk = substr($chunk, $start);
        }

        return $chunk;
    }

    private static function renderText(Data $data): string
    {
        $dumper = new CliDumper;
        $dumper->setColors(false);

        return rtrim((string) $dumper->dump($data, true));
    }

    /**
     * 呼叫 dump 的那一行：往回找第一個不在 vendor、也不是 Linker 除錯層的 frame。
     * 全域 dump()、$this->dump()、collect()->dump() 都會落在業務程式碼上。
     *
     * @return array{0: string, 1: string, 2: int|null}|null
     */
    public static function source(): ?array
    {
        $skip = [
            __FILE__,
            (string) realpath(__DIR__.'/LinkerHtmlDumper.php'),
            (string) (new \ReflectionClass(LinkerComponent::class))->getFileName(),
        ];
        $vendor = base_path('vendor').DIRECTORY_SEPARATOR;

        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 30) as $frame) {
            $file = $frame['file'] ?? null;

            if ($file === null || str_starts_with($file, $vendor) || in_array($file, $skip, true)) {
                continue;
            }

            $relative = str_starts_with($file, base_path())
                ? ltrim(substr($file, strlen(base_path())), DIRECTORY_SEPARATOR)
                : $file;

            return [$file, $relative, $frame['line'] ?? null];
        }

        return null;
    }

    private static function warnProduction(int $calls): void
    {
        $request = request();

        Log::warning('linker: 正式環境呼叫了 dump()/dd()，內容已丟棄', [
            'calls' => $calls,
            'path' => $request->path(),
            'method' => $request->input('method'),
        ]);
    }
}
