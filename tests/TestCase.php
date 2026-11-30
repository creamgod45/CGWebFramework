<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * 測試只准碰測試專用的資料庫。
     *
     * 這一關排在 createApplication() —— 比 RefreshDatabase 的 migrate:fresh
     * 更早。真的出過事：開發機跑過 `php artisan optimize` 之後，設定被快取，
     * phpunit.xml 的 DB_CONNECTION=sqlite 完全不生效，測試直接連到 .env 的
     * pgsql 開發庫，RefreshDatabase 把整個開發庫清空。
     *
     * phpunit.xml 已把 APP_CONFIG_CACHE 指到測試專用路徑（開發的設定快取
     * 讀不到），這裡是第二道：不管設定從哪來，不安全就拒絕整輪測試。
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $this->assertSafeTestDatabase($app);

        return $app;
    }

    protected function assertSafeTestDatabase(Application $app): void
    {
        $reasons = [];

        if ($app->configurationIsCached()) {
            $reasons[] = '設定是從快取載入的（'.$app->getCachedConfigPath().'），phpunit.xml 的環境變數不會生效';
        }

        if (! $app->environment('testing')) {
            $reasons[] = 'APP_ENV 是「'.$app->environment().'」，不是 testing';
        }

        $name = (string) $app['config']->get('database.default');
        $connection = (array) $app['config']->get("database.connections.{$name}", []);

        if (! $this->isTestDatabase($connection)) {
            $reasons[] = sprintf(
                '預設連線 %s 指向 %s:%s，不是測試專用資料庫（sqlite :memory:，或名稱以 _test / _testing 結尾）',
                $name,
                $connection['driver'] ?? '?',
                $connection['database'] ?? '?',
            );
        }

        if ($reasons !== []) {
            throw new RuntimeException(
                "拒絕執行測試，避免清掉開發資料庫：\n  - ".implode("\n  - ", $reasons)
                ."\n處理方式：php artisan optimize:clear，並確認 phpunit.xml 的 DB_* 設定。"
            );
        }
    }

    protected function isTestDatabase(array $connection): bool
    {
        // DB_URL 會蓋掉 database 欄位，看不出實際連到哪裡就一律不放行
        if (filled($connection['url'] ?? null)) {
            return false;
        }

        $database = (string) ($connection['database'] ?? '');

        if (($connection['driver'] ?? null) === 'sqlite') {
            return $database === ':memory:' || preg_match('/(_test|_testing)\.sqlite$/', $database) === 1;
        }

        return preg_match('/(_test|_testing)$/', $database) === 1;
    }
}
