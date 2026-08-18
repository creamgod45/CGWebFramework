<?php

namespace App\Support\FileDrop;

use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

/**
 * 每一次上傳工作階段的授權票。
 *
 * 與 renderBlade 的 key 同一個思路，但更嚴格：token 是「一個 uploadId 一張」，
 * 而不是全域一張。好處是：
 *   - 分塊請求可以無狀態地驗證歸屬（這個 chunk 真的屬於這次上傳嗎）
 *   - 一次上傳被中止不會影響其他同時進行的上傳
 *   - token 帶著擁有者與檔案 metadata，chunk 端點不必再信任前端送的檔名 / 大小
 *
 * 存在 session，所以跨裝置 / 跨瀏覽器不通用 —— 這正是要的。
 */
class FileDropToken
{
    public const SESSION_KEY = 'cg_filedrop_tickets';

    /** 一張票最長活多久（秒）。大檔案上傳可能很久，但不該無限期 */
    public const TTL = 7200;

    /** 同時允許存在的票數上限，避免 session 無限膨脹 */
    public const MAX_TICKETS = 40;

    /**
     * 發一張票。回傳 [uploadId, token]。
     *
     * @param  array  $meta  伺服器要記住的檔案資訊，chunk 階段以此為準
     */
    public static function issue(array $meta): array
    {
        $tickets = self::all();

        // 先清掉過期的，再檢查上限
        $tickets = array_filter($tickets, fn (array $t) => $t['expires_at'] > time());

        if (count($tickets) >= self::MAX_TICKETS) {
            // 丟掉最舊的那張
            uasort($tickets, fn ($a, $b) => $a['expires_at'] <=> $b['expires_at']);
            array_shift($tickets);
        }

        $uploadId = (string) Str::uuid();

        $tickets[$uploadId] = [
            'token' => Str::random(64),
            'expires_at' => time() + self::TTL,
            'received' => 0,
            'meta' => $meta,
        ];

        self::put($tickets);

        return [$uploadId, $tickets[$uploadId]['token']];
    }

    /** 驗票。定值比對，避免比對耗時洩漏內容 */
    public static function verify(string $uploadId, string $token): ?array
    {
        $ticket = self::all()[$uploadId] ?? null;

        if ($ticket === null || $ticket['expires_at'] <= time()) {
            return null;
        }

        return hash_equals($ticket['token'], $token) ? $ticket : null;
    }

    /** 記錄已收到的位元組數，chunk 端點靠它擋掉亂序或重放 */
    public static function advance(string $uploadId, int $received): void
    {
        $tickets = self::all();

        if (! isset($tickets[$uploadId])) {
            return;
        }

        $tickets[$uploadId]['received'] = $received;

        self::put($tickets);
    }

    public static function revoke(string $uploadId): void
    {
        $tickets = self::all();

        unset($tickets[$uploadId]);

        self::put($tickets);
    }

    public static function all(): array
    {
        $tickets = Session::get(self::SESSION_KEY, []);

        return is_array($tickets) ? $tickets : [];
    }

    protected static function put(array $tickets): void
    {
        Session::put(self::SESSION_KEY, $tickets);
    }
}
